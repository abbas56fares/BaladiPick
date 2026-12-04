<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ownership boundaries between tenants. One shop must never read or move
 * another shop's orders, and a driver must never touch an order they do not
 * hold.
 *
 * Some tests here are marked as documenting current behaviour rather than
 * asserting desired behaviour; each says so explicitly and names the decision
 * that is still outstanding.
 */
class OrderSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $shopOwner;

    private Shop $shop;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->shopOwner = User::factory()->shop()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->shopOwner->id]);
        $this->driver = User::factory()->delivery('bike')->create();
    }

    #[Test]
    public function a_shop_cannot_view_another_shops_order(): void
    {
        $rivalOwner = User::factory()->shop()->create();
        $rivalShop = Shop::factory()->create(['user_id' => $rivalOwner->id]);
        $order = Order::factory()->create(['shop_id' => $rivalShop->id]);

        $this->actingAs($this->shopOwner)
            ->get("/shop/orders/{$order->id}")
            ->assertNotFound();
    }

    #[Test]
    public function a_shop_cannot_confirm_pickup_on_another_shops_order(): void
    {
        $rivalOwner = User::factory()->shop()->create();
        $rivalShop = Shop::factory()->create(['user_id' => $rivalOwner->id]);
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $rivalShop->id]);

        $this->actingAs($this->shopOwner)
            ->post("/shop/orders/{$order->id}/verify-pickup", ['qr_code' => $order->qr_code])
            ->assertNotFound();

        $this->assertFalse($order->fresh()->qr_verified);
    }

    #[Test]
    public function a_driver_cannot_view_an_order_they_do_not_hold(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $stranger = User::factory()->delivery('bike')->create();

        $this->actingAs($stranger)
            ->get("/delivery/orders/{$order->id}")
            ->assertNotFound();
    }

    #[Test]
    public function a_driver_cannot_submit_an_otp_for_an_order_they_do_not_hold(): void
    {
        $order = Order::factory()->inTransit($this->driver, '654321')->create(['shop_id' => $this->shop->id]);
        $stranger = User::factory()->delivery('bike')->create();

        $this->actingAs($stranger)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '654321'])
            ->assertNotFound();

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    #[Test]
    public function the_otp_must_be_six_characters(): void
    {
        $order = Order::factory()->inTransit($this->driver, '654321')->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '123'])
            ->assertSessionHasErrors('otp');

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    #[Test]
    public function each_accepted_order_gets_its_own_qr_code(): void
    {
        $first = Order::factory()->create(['shop_id' => $this->shop->id]);
        $second = Order::factory()->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)->post("/delivery/orders/{$first->id}/accept");
        $this->actingAs($this->driver)->post("/delivery/orders/{$second->id}/accept");

        $this->assertNotSame(
            $first->fresh()->qr_code,
            $second->fresh()->qr_code,
            'A QR code reused across orders would let one pickup confirm another.'
        );
    }

    /**
     * DOCUMENTS CURRENT BEHAVIOUR — this is a hole, not a feature.
     *
     * DeliveryController::verifyQR lets the driver confirm their own pickup
     * using the QR string that the app displays to them on the order page.
     * The route is not linked from any view, but it is reachable, and it
     * bypasses the shop entirely: the whole point of the QR step is that the
     * *shop* attests the driver physically collected the goods.
     *
     * Fix: delete the route and the method, leaving shop.orders.verify-pickup
     * as the only way into in_transit. Flip this test once that is done.
     */
    #[Test]
    public function a_driver_cannot_confirm_their_own_pickup(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        // There is no driver-side QR route any more. It used to exist, it moved
        // an order to in_transit without the shop, and it never minted the
        // client's code — so an order that took it could never be delivered.
        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-qr", ['qr_code' => $order->qr_code])
            ->assertNotFound();

        $this->assertSame(
            'pending',
            $order->fresh()->status,
            'Only the shop may confirm a pickup.'
        );
    }

    #[Test]
    public function the_stored_delivery_code_is_never_the_code_itself(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->shop->user)
            ->post("/shop/orders/{$order->id}/verify-pickup", ['qr_code' => $order->qr_code]);

        $stored = $order->fresh()->delivery_otp;

        $this->assertStringStartsWith('$2y$', $stored, 'A readable code in the database is a readable code in a backup.');
        $this->assertGreaterThan(50, strlen($stored));
    }

    #[Test]
    public function the_delivery_code_is_not_exposed_through_the_orders_json(): void
    {
        $order = Order::factory()->inTransit($this->driver, '654321')->create(['shop_id' => $this->shop->id]);

        // This endpoint returns whole order models, which is exactly how a
        // credential leaks if the model does not hide it.
        $response = $this->actingAs($this->driver)
            ->getJson('/delivery/orders/accepted')
            ->assertOk();

        $payload = $response->json('orders.0');

        $this->assertArrayNotHasKey('delivery_otp', $payload, 'The hash must not travel with the order.');
        $this->assertStringNotContainsString($order->delivery_otp, $response->getContent());

        // The deadline is fine to expose — it is what tells a driver the code
        // needs re-issuing — and the order's own QR code belongs to them.
        $this->assertArrayHasKey('delivery_otp_expires_at', $payload);
        $this->assertNotNull($order->delivery_otp);
    }

    /**
     * DOCUMENTS CURRENT BEHAVIOUR — the `profit` column carries two different
     * meanings depending on who reads it.
     *
     * ShopController::storeOrder writes `profit = order_price`, i.e. the
     * shop's revenue. But delivery/order-details.blade.php shows that same
     * column to the driver as "Your Profit", and DeliveryController::dashboard
     * sums it as the driver's total earnings.
     *
     * So an order created through the UI tells the driver they earned the full
     * value of the goods. The seeders write the other meaning (half the
     * delivery fee), which is why the demo data looks correct and real orders
     * do not.
     *
     * Needs a product decision before it can be fixed; the unused
     * `shop_profit_percentage` setting suggests the intended split was
     * delivery_cost * 0.50.
     */
    #[Test]
    public function order_profit_currently_mirrors_the_order_price(): void
    {
        $this->actingAs($this->shopOwner)->post('/shop/orders', [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ]);

        $order = Order::first();

        $this->assertSame('15.00', (string) $order->profit);
        $this->assertNotSame(
            (string) $order->delivery_cost,
            (string) $order->profit,
            'Known gap: the driver is shown the order value as their own earnings.'
        );
    }
}
