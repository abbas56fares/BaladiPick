<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\DeliveryCostCalculator;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a real order ends up costing, using the settings the application
 * actually ships rather than values invented by a test.
 *
 * Provenance matters here and is easy to get wrong: the live pricing keys
 * (`*_base_fee`, `*_rate_per_km`, `*_min_charge`, `*_max_distance` and
 * `fuel_adjustment`) are inserted by the **settings migration**.
 * `SettingsSeeder` creates nothing at all: it asserts that every key the
 * application reads is present and throws if one is missing.
 *
 * It used to write a second, parallel set — `*_base_cost`, `*_per_km_cost`,
 * `shop_profit_percentage`, `max_cancellation_count`, `cooldown_duration_hours`,
 * `app_timezone` — that nothing in the codebase read, so reading the seeder
 * alone gave entirely the wrong picture of how an order was priced. That set
 * was removed, and `the_seeder_no_longer_writes_a_parallel_set_of_pricing_keys`
 * below is what keeps it gone.
 */
class OrderPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $shopOwner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();
        Cache::flush();

        $this->shopOwner = User::factory()->shop()->create();
        $this->shop = Shop::factory()->create(['user_id' => $this->shopOwner->id]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'client_name' => 'Rami Khoury',
            'client_phone' => '71234567',
            // ~1.7 km from the shop's Beirut pin: inside every vehicle's range.
            'client_lat' => (float) $this->shop->latitude + 0.012,
            'client_lng' => (float) $this->shop->longitude + 0.012,
            'order_contents' => 'Coffee and pastries',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ], $overrides);
    }

    #[Test]
    public function the_shipped_settings_price_a_delivery_above_zero(): void
    {
        $this->seed(SettingsSeeder::class);
        Cache::flush();

        $this->assertGreaterThan(
            0,
            DeliveryCostCalculator::calculate('bike', 5),
            'A 5 km bike delivery priced from the shipped settings must not be free.'
        );
    }

    #[Test]
    public function the_shipped_settings_keep_a_bike_on_short_trips(): void
    {
        $this->seed(SettingsSeeder::class);
        Cache::flush();

        $this->assertSame(10, DeliveryCostCalculator::getMaxDistance('bike'));
        $this->assertSame(90, DeliveryCostCalculator::getMaxDistance('car'));
    }

    #[Test]
    public function a_created_order_carries_a_real_price(): void
    {
        $this->actingAs($this->shopOwner)->post('/shop/orders', $this->payload());

        $order = Order::first();

        $this->assertNotNull($order);
        $this->assertGreaterThan(0, (float) $order->distance_km);
        $this->assertGreaterThan(
            0,
            (float) $order->delivery_cost,
            'An order saved with a zero delivery cost would pay the driver nothing.'
        );
    }

    #[Test]
    public function the_shops_pin_is_copied_onto_the_order(): void
    {
        $this->actingAs($this->shopOwner)->post('/shop/orders', $this->payload());

        $order = Order::first();

        $this->assertEqualsWithDelta((float) $this->shop->latitude, (float) $order->shop_lat, 0.0001);
        $this->assertEqualsWithDelta((float) $this->shop->longitude, (float) $order->shop_lng, 0.0001);
    }

    #[Test]
    public function a_long_trip_is_refused_for_a_bike_but_allowed_for_a_car(): void
    {
        // Tripoli, ~67 km from the shop's Beirut pin.
        $tripoli = ['client_lat' => 34.4363, 'client_lng' => 35.8497];

        $this->actingAs($this->shopOwner)
            ->post('/shop/orders', $this->payload($tripoli + ['vehicle_type' => 'bike']));

        $this->assertSame(0, Order::count(), 'A 67 km bike order exceeds the 10 km limit.');

        $this->actingAs($this->shopOwner)
            ->post('/shop/orders', $this->payload($tripoli + ['vehicle_type' => 'car']));

        $this->assertSame(1, Order::count(), 'The same trip is within a car\'s 90 km range.');
    }

    #[Test]
    public function the_seeder_no_longer_writes_a_parallel_set_of_pricing_keys(): void
    {
        $this->seed(SettingsSeeder::class);
        Cache::flush();

        // The keys the calculator reads come from the settings migration.
        $this->assertSame('2.00', \App\Models\Setting::get('bike_base_fee'));

        // SettingsSeeder used to write a second set — bike_base_cost,
        // shop_profit_percentage and eight more — that no code ever read. It
        // was dead configuration that misled anyone reading the seeder to find
        // out how pricing worked. This pins its removal.
        foreach ([
            'bike_base_cost', 'bike_per_km_cost',
            'car_base_cost', 'car_per_km_cost',
            'pickup_base_cost', 'pickup_per_km_cost',
            'shop_profit_percentage', 'max_cancellation_count',
            'cooldown_duration_hours', 'app_timezone',
        ] as $deadKey) {
            $this->assertDatabaseMissing('settings', ['key' => $deadKey]);
        }
    }

    #[Test]
    public function the_seeder_refuses_to_run_when_a_live_setting_is_missing(): void
    {
        \App\Models\Setting::where('key', 'bike_base_fee')->delete();

        // Better to fail at seed time than to price every bike delivery at the
        // calculator's zero fallback.
        $this->expectException(\RuntimeException::class);

        $this->seed(SettingsSeeder::class);
    }
}
