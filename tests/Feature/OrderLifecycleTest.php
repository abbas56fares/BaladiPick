<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The full journey of an order: a shop creates it, a driver accepts it, the
 * shop confirms handover by QR, and the client's OTP closes it out.
 *
 * This is the application's reason to exist, so it is covered end to end as
 * well as step by step.
 */
class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $shopOwner;

    private Shop $shop;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();

        // Broadcasting is configured to the null driver under test, but events
        // are faked so that a missing Pusher key can never fail a test run.
        Event::fake();

        $this->shopOwner = User::factory()->shop()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->shopOwner->id]);
        $this->driver = User::factory()->delivery('bike')->create();
    }

    #[Test]
    public function a_shop_owner_can_create_an_order(): void
    {
        $this->actingAs($this->shopOwner)
            ->post('/shop/orders', [
                'client_name' => 'John Anderson',
                'client_phone' => '71234567',
                'client_lat' => 33.9038,   // ~1.1km from the shop
                'client_lng' => 35.5118,
                'order_contents' => 'Coffee and pastries',
                'order_price' => 15.00,
                'vehicle_type' => 'bike',
            ])
            ->assertRedirect(route('shop.orders'));

        $this->assertDatabaseHas('orders', [
            'shop_id' => $this->shop->id,
            'client_name' => 'John Anderson',
            'status' => 'available',
            'vehicle_type' => 'bike',
            'delivery_id' => null,
        ]);
    }

    #[Test]
    public function creating_an_order_computes_distance_and_delivery_cost(): void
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

        $this->assertNotNull($order->distance_km, 'Distance must be derived, never trusted from the client.');
        $this->assertGreaterThan(0, (float) $order->distance_km);
        $this->assertGreaterThan(0, (float) $order->delivery_cost);
    }

    #[Test]
    public function creating_an_order_writes_an_audit_log(): void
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

        $this->assertDatabaseHas('order_logs', [
            'order_id' => Order::first()->id,
            'changed_by' => $this->shopOwner->id,
            'status' => 'available',
        ]);
    }

    #[Test]
    public function an_order_beyond_the_vehicles_range_is_rejected(): void
    {
        // Tripoli is ~65km from the Beirut shop, far outside a bike's 10km limit.
        $this->actingAs($this->shopOwner)
            ->post('/shop/orders', [
                'client_name' => 'Too Far',
                'client_phone' => '71234567',
                'client_lat' => 34.4367,
                'client_lng' => 35.8497,
                'order_contents' => 'Coffee',
                'order_price' => 15.00,
                'vehicle_type' => 'bike',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function an_unverified_shop_cannot_create_orders(): void
    {
        $pending = User::factory()->shop()->pendingApproval()->create();
        Shop::factory()->create(['user_id' => $pending->id]);

        $this->actingAs($pending)
            ->post('/shop/orders', [
                'client_name' => 'John Anderson',
                'client_phone' => '71234567',
                'client_lat' => 33.9038,
                'client_lng' => 35.5118,
                'order_contents' => 'Coffee',
                'order_price' => 15.00,
                'vehicle_type' => 'bike',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function a_shop_without_a_map_pin_cannot_create_orders(): void
    {
        $owner = User::factory()->shop()->create();
        Shop::factory()->withoutPin()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->post('/shop/orders', [
                'client_name' => 'John Anderson',
                'client_phone' => '71234567',
                'client_lat' => 33.9038,
                'client_lng' => 35.5118,
                'order_contents' => 'Coffee',
                'order_price' => 15.00,
                'vehicle_type' => 'bike',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function order_creation_validates_its_input(): void
    {
        $this->actingAs($this->shopOwner)
            ->post('/shop/orders', [])
            ->assertSessionHasErrors([
                'client_name',
                'client_phone',
                'client_lat',
                'client_lng',
                'order_contents',
                'order_price',
                'vehicle_type',
            ]);
    }

    #[Test]
    public function a_driver_can_accept_an_available_order(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertRedirect(route('delivery.orders.show', $order->id));

        $order->refresh();

        $this->assertSame('pending', $order->status);
        $this->assertSame($this->driver->id, $order->delivery_id);
        $this->assertNotNull($order->qr_code, 'Accepting must mint the pickup QR code.');
    }

    #[Test]
    public function a_second_driver_cannot_accept_an_already_taken_order(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $rival = User::factory()->delivery('bike')->create();

        $this->actingAs($rival)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame($this->driver->id, $order->fresh()->delivery_id);
    }

    #[Test]
    public function an_unverified_driver_cannot_accept_orders(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);
        $pending = User::factory()->delivery('bike')->pendingApproval()->create();

        $this->actingAs($pending)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame('available', $order->fresh()->status);
    }

    #[Test]
    public function the_shop_confirms_pickup_with_the_qr_code_and_an_otp_is_issued(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $response = $this->actingAs($this->shopOwner)
            ->post("/shop/orders/{$order->id}/verify-pickup", ['qr_code' => $order->qr_code])
            ->assertSessionHas('success');

        $order->refresh();

        $this->assertTrue($order->qr_verified);
        $this->assertSame('in_transit', $order->status);
        $this->assertNotNull($order->delivery_otp, 'Confirming pickup must issue the client code.');

        // The code is stored hashed and shown to the shop exactly once, in the
        // flash message, because the shop is what passes it to the client.
        $this->assertNotSame(6, strlen($order->delivery_otp), 'The code must not be stored in plain text.');
        $this->assertStringStartsWith('$2y$', $order->delivery_otp);
        $this->assertNotNull($order->delivery_otp_expires_at, 'A code without a deadline never expires.');
        $this->assertTrue($order->delivery_otp_expires_at->isFuture());

        $code = $this->codeFromFlash($response->baseResponse->getSession()->get('success'));
        $this->assertTrue(Hash::check($code, $order->delivery_otp), 'The code shown to the shop must be the one stored.');
    }

    #[Test]
    public function an_expired_code_cannot_close_an_order(): void
    {
        $order = Order::factory()->withExpiredOtp($this->driver, '654321')->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '654321'])
            ->assertSessionHas('error');

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    #[Test]
    public function a_driver_can_have_a_new_code_issued(): void
    {
        $order = Order::factory()->inTransit($this->driver, '111111')->create(['shop_id' => $this->shop->id]);
        $previousHash = $order->delivery_otp;

        $response = $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/generate-otp")
            ->assertSessionHas('success');

        $order->refresh();

        $this->assertNotSame($previousHash, $order->delivery_otp, 'Re-issuing must mint a different code.');
        $this->assertFalse(Hash::check('111111', $order->delivery_otp), 'The old code must stop working.');

        $code = $this->codeFromFlash($response->baseResponse->getSession()->get('success'));
        $this->assertTrue(Hash::check($code, $order->delivery_otp));
    }

    #[Test]
    public function a_code_cannot_be_re_issued_before_the_order_is_picked_up(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/generate-otp")
            ->assertSessionHas('error');

        $this->assertNull($order->fresh()->delivery_otp);
    }

    /**
     * The six-digit code out of a flash message. The code exists in plain text
     * in exactly one place — the message handed to whoever has to pass it on —
     * so this is how a test gets hold of it.
     */
    private function codeFromFlash(string $message): string
    {
        preg_match('/\\b(\\d{6})\\b/', $message, $matches);

        $this->assertNotEmpty($matches, "No six-digit code in the message: {$message}");

        return $matches[1];
    }

    #[Test]
    public function a_wrong_qr_code_does_not_confirm_pickup(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->shopOwner)
            ->post("/shop/orders/{$order->id}/verify-pickup", ['qr_code' => 'ORDER-FORGED-0000'])
            ->assertSessionHas('error');

        $order->refresh();

        $this->assertFalse($order->qr_verified);
        $this->assertSame('pending', $order->status);
    }

    #[Test]
    public function the_driver_closes_the_order_with_the_clients_otp(): void
    {
        $order = Order::factory()->inTransit($this->driver, '654321')->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '654321'])
            ->assertRedirect(route('delivery.dashboard'));

        $order->refresh();

        $this->assertTrue($order->delivery_verified);
        $this->assertSame('delivered', $order->status);
        $this->assertNotNull($order->delivery_verified_at);
    }

    #[Test]
    public function a_wrong_otp_does_not_close_the_order(): void
    {
        $order = Order::factory()->inTransit($this->driver, '654321')->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '000000'])
            ->assertSessionHas('error');

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    #[Test]
    public function an_otp_cannot_close_an_order_that_was_never_picked_up(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $order->update(['delivery_otp' => '654321']);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '654321'])
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
    }

    #[Test]
    public function the_whole_journey_runs_end_to_end(): void
    {
        // 1. The shop posts the job.
        $this->actingAs($this->shopOwner)->post('/shop/orders', [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee and pastries',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ]);

        $order = Order::first();
        $this->assertSame('available', $order->status);

        // 2. A driver takes it.
        $this->actingAs($this->driver)->post("/delivery/orders/{$order->id}/accept");
        $this->assertSame('pending', $order->fresh()->status);

        // 3. The shop hands the package over against the QR code, and is shown
        //    the client's code once.
        $pickup = $this->actingAs($this->shopOwner)->post("/shop/orders/{$order->id}/verify-pickup", [
            'qr_code' => $order->fresh()->qr_code,
        ]);
        $this->assertSame('in_transit', $order->fresh()->status);

        $code = $this->codeFromFlash($pickup->baseResponse->getSession()->get('success'));

        // 4. The client's code closes it at the door. It is read from the
        //    message, not from the database, because only a hash is stored.
        $this->actingAs($this->driver)->post("/delivery/orders/{$order->id}/verify-otp", [
            'otp' => $code,
        ]);
        $this->assertSame('delivered', $order->fresh()->status);

        // The spent code is cleared once it has been used.
        $this->assertNull($order->fresh()->delivery_otp);

        // Every transition left a trace.
        $this->assertDatabaseCount('order_logs', 4);
    }
}
