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
 * Which orders reach which driver, and which orders a shop is shown.
 *
 * The lifecycle tests prove an order can travel from creation to delivery.
 * These prove it is only ever offered to someone equipped to carry it, and
 * only ever visible to the people entitled to see it — a bike driver must not
 * be handed a pickup-truck job, and a shop must not see a competitor's orders.
 */
class OrderMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();
    }

    #[Test]
    public function a_driver_is_only_offered_orders_matching_their_vehicle(): void
    {
        $driver = User::factory()->delivery('bike')->create();

        $bikeOrder = Order::factory()->vehicle('bike')->create(['status' => 'available']);
        $carOrder = Order::factory()->vehicle('car')->create(['status' => 'available']);
        $pickupOrder = Order::factory()->vehicle('pickup')->create(['status' => 'available']);

        $response = $this->actingAs($driver)->getJson('/delivery/orders/available');

        $response->assertOk();
        $offered = collect($response->json('orders'))->pluck('id')->all();

        $this->assertContains($bikeOrder->id, $offered);
        $this->assertNotContains($carOrder->id, $offered);
        $this->assertNotContains($pickupOrder->id, $offered);
    }

    #[Test]
    public function the_offer_list_reports_the_drivers_own_vehicle_and_range(): void
    {
        $driver = User::factory()->delivery('bike')->create();

        $response = $this->actingAs($driver)->getJson('/delivery/orders/available');

        $response->assertOk();
        $this->assertSame('bike', $response->json('vehicle_type'));
        $this->assertSame(10, $response->json('max_distance'));
    }

    #[Test]
    public function a_driver_with_no_vehicle_type_is_offered_nothing(): void
    {
        $driver = User::factory()->delivery()->create(['vehicle_type' => null]);
        Order::factory()->create(['status' => 'available']);

        $response = $this->actingAs($driver)->getJson('/delivery/orders/available');

        $response->assertOk();
        $this->assertSame([], $response->json('orders'));
    }

    #[Test]
    public function only_available_orders_are_offered(): void
    {
        $driver = User::factory()->delivery('bike')->create();
        $otherDriver = User::factory()->delivery('bike')->create();

        $free = Order::factory()->vehicle('bike')->create(['status' => 'available']);
        $taken = Order::factory()->vehicle('bike')->acceptedBy($otherDriver)->create();

        $response = $this->actingAs($driver)->getJson('/delivery/orders/available');

        $offered = collect($response->json('orders'))->pluck('id')->all();

        $this->assertContains($free->id, $offered);
        $this->assertNotContains($taken->id, $offered, 'An order another driver holds must not be re-offered.');
    }

    #[Test]
    public function a_shop_owner_cannot_accept_an_order(): void
    {
        $shopOwner = User::factory()->shop()->create();
        $order = Order::factory()->create(['status' => 'available']);

        $this->actingAs($shopOwner)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertForbidden();

        $this->assertSame('available', $order->refresh()->status);
        $this->assertNull($order->delivery_id);
    }

    #[Test]
    public function a_shop_is_only_shown_its_own_orders_in_the_list(): void
    {
        $owner = User::factory()->shop()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $mine = Order::factory()->for($shop)->create(['client_name' => 'Rami Khoury']);

        $rivalOwner = User::factory()->shop()->create();
        $rivalShop = Shop::factory()->create(['user_id' => $rivalOwner->id]);
        $theirs = Order::factory()->for($rivalShop)->create(['client_name' => 'Zeina Haddad']);

        $response = $this->actingAs($owner)->get('/shop/orders');

        $response->assertOk();
        $response->assertSee($mine->client_name);
        $response->assertDontSee($theirs->client_name);
    }

    #[Test]
    public function a_delivered_order_cannot_be_delivered_a_second_time(): void
    {
        $driver = User::factory()->delivery()->create();
        $order = Order::factory()->delivered($driver)->create();

        $deliveredAt = $order->delivery_verified_at;

        $this->actingAs($driver)->post("/delivery/orders/{$order->id}/verify-otp", [
            'otp' => $order->delivery_otp ?? '123456',
        ]);

        $order->refresh();

        $this->assertSame('delivered', $order->status);
        $this->assertEquals($deliveredAt, $order->delivery_verified_at, 'Re-submitting an OTP must not restamp a closed order.');
    }
}
