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
 * Drivers who accept an order and then drop it leave a shop waiting, so
 * cancelling carries an escalating lockout. This is the app's existing
 * anti-abuse mechanism and the foundation the public demo will lean on.
 */
class DeliveryCooldownTest extends TestCase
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
    public function cancelling_returns_the_order_to_the_pool(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)->post("/delivery/orders/{$order->id}/cancel");

        $order->refresh();

        $this->assertSame('available', $order->status);
        $this->assertNull($order->delivery_id);
        $this->assertNull($order->qr_code, 'The stale QR code must not survive a cancellation.');
    }

    #[Test]
    public function cancelling_puts_the_driver_on_cooldown(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)->post("/delivery/orders/{$order->id}/cancel");

        $this->driver->refresh();

        $this->assertSame(1, $this->driver->cancellation_count);
        $this->assertNotNull($this->driver->cooldown_all_until);
        $this->assertTrue($this->driver->cooldown_all_until->isFuture());
    }

    #[Test]
    public function the_cooldown_lengthens_with_each_cancellation(): void
    {
        $first = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $this->actingAs($this->driver)->post("/delivery/orders/{$first->id}/cancel");
        $afterFirst = $this->driver->fresh()->cooldown_all_until;

        // Clear the lockout so a second acceptance is possible, but keep the count.
        $this->driver->update(['cooldown_all_until' => null]);

        $second = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $this->actingAs($this->driver)->post("/delivery/orders/{$second->id}/cancel");
        $afterSecond = $this->driver->fresh()->cooldown_all_until;

        $this->assertSame(2, $this->driver->fresh()->cancellation_count);
        $this->assertTrue(
            $afterSecond->greaterThan($afterFirst),
            'A repeat offender must wait longer than a first-time one.'
        );
    }

    #[Test]
    public function a_driver_on_cooldown_cannot_accept_new_orders(): void
    {
        $cooling = User::factory()->delivery('bike')->onCooldown()->create();
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);

        $this->actingAs($cooling)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame('available', $order->fresh()->status);
    }

    #[Test]
    public function a_driver_whose_cooldown_has_expired_can_accept_again(): void
    {
        $expired = User::factory()->delivery('bike')->create([
            'cooldown_all_until' => now()->subMinute(),
            'cancellation_count' => 2,
        ]);
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);

        $this->actingAs($expired)->post("/delivery/orders/{$order->id}/accept");

        $this->assertSame('pending', $order->fresh()->status);
    }

    #[Test]
    public function a_driver_cannot_cancel_an_order_they_do_not_hold(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);
        $stranger = User::factory()->delivery('bike')->create();

        $this->actingAs($stranger)
            ->post("/delivery/orders/{$order->id}/cancel")
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame($this->driver->id, $order->fresh()->delivery_id);
    }

    #[Test]
    public function an_order_already_in_transit_cannot_be_cancelled(): void
    {
        $order = Order::factory()->inTransit($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)
            ->post("/delivery/orders/{$order->id}/cancel")
            ->assertSessionHas('error');

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    #[Test]
    public function cancelling_is_recorded_in_the_audit_log(): void
    {
        $order = Order::factory()->acceptedBy($this->driver)->create(['shop_id' => $this->shop->id]);

        $this->actingAs($this->driver)->post("/delivery/orders/{$order->id}/cancel");

        $this->assertDatabaseHas('order_logs', [
            'order_id' => $order->id,
            'changed_by' => $this->driver->id,
            'status' => 'cancelled',
        ]);
    }
}
