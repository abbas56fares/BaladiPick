<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * DOCUMENTS A KNOWN BUG — these tests assert what the application currently
 * does, not what it should do.
 *
 * SetTimezoneMiddleware calls date_default_timezone_set() and rewrites
 * config('app.timezone') on every authenticated request. That is process-wide
 * state, so Laravel writes created_at/updated_at in whichever timezone the
 * acting user happens to be in, and reads them back interpreted in whichever
 * timezone the *reading* user is in.
 *
 * Consequences:
 *   - The orders table holds timestamps in mixed timezones.
 *   - Admin reports that sort or filter by date compare incomparable values.
 *   - cooldown_all_until, written in one timezone and read in another, can
 *     expire early or late.
 *
 * The fix is to store every timestamp in UTC (leave config('app.timezone')
 * alone) and convert to the viewer's timezone only at render time — the
 * Order model's existing createdAt() accessor already does exactly that, which
 * means the middleware is both wrong and redundant.
 *
 * When that fix lands, these tests should be inverted to assert consistency.
 */
class TimezoneConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    private function createOrderAs(User $owner): void
    {
        $this->actingAs($owner)->post('/shop/orders', [
            'client_name' => 'Client',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee',
            'order_price' => 10.00,
            'vehicle_type' => 'bike',
        ]);
    }

    #[Test]
    public function two_orders_created_at_the_same_moment_are_stored_hours_apart(): void
    {
        $utcOwner = User::factory()->shop()->inTimezone('UTC')->create();
        Shop::factory()->create(['user_id' => $utcOwner->id]);

        $beirutOwner = User::factory()->shop()->inTimezone('Asia/Beirut')->create();
        Shop::factory()->create(['user_id' => $beirutOwner->id]);

        $this->createOrderAs($utcOwner);
        $this->createOrderAs($beirutOwner);

        $timestamps = DB::table('orders')->orderBy('id')->pluck('created_at');

        $this->assertCount(2, $timestamps);
        $this->assertNotSame(
            substr($timestamps[0], 0, 13),  // compare to the hour
            substr($timestamps[1], 0, 13),
            'Known bug: identical creation moments are stored in different timezones.'
        );
    }

    #[Test]
    public function a_cooldown_written_in_utc_is_misread_for_a_user_further_east(): void
    {
        // Written outside a request (seeder, console command, queue job) and so
        // recorded in UTC, then read inside a request under Asia/Beirut.
        $driver = User::factory()
            ->delivery('bike')
            ->inTimezone('Asia/Beirut')
            ->create([
                'cooldown_all_until' => now()->addMinutes(30),
                'cancellation_count' => 1,
            ]);

        $owner = User::factory()->shop()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $order = Order::factory()->create(['shop_id' => $shop->id]);

        $this->actingAs($driver)->post("/delivery/orders/{$order->id}/accept");

        $this->assertSame(
            'pending',
            $order->fresh()->status,
            'Known bug: a 30-minute cooldown is skipped because Beirut is ahead of UTC.'
        );
    }

    #[Test]
    public function the_same_cooldown_is_enforced_correctly_for_a_utc_user(): void
    {
        // The control case: with no timezone shift, the lockout works.
        $driver = User::factory()
            ->delivery('bike')
            ->inTimezone('UTC')
            ->create([
                'cooldown_all_until' => now()->addMinutes(30),
                'cancellation_count' => 1,
            ]);

        $owner = User::factory()->shop()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $order = Order::factory()->create(['shop_id' => $shop->id]);

        $this->actingAs($driver)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame('available', $order->fresh()->status);
    }
}
