<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\DeliveryCostCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pricing is the one piece of business logic in this app that produces a
 * number a shop owner and a driver both get paid against, so it is worth
 * pinning down precisely.
 *
 * The pricing settings are inserted by the create_settings_table migration,
 * which RefreshDatabase runs, so the defaults asserted here are the same ones
 * a freshly cloned installation gets.
 */
class DeliveryCostCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Setting::get() memoises through the cache; clear it so each test
        // reads the values this test actually wrote.
        Cache::flush();
    }

    #[Test]
    public function it_applies_the_base_fee_plus_distance_rate(): void
    {
        // bike: base 2.00 + (10km * 0.30) = 5.00, above the 3.00 minimum.
        $this->assertSame(5.00, DeliveryCostCalculator::calculate('bike', 10.0));
    }

    #[Test]
    public function it_falls_back_to_the_minimum_charge_on_short_trips(): void
    {
        // bike: base 2.00 + (1km * 0.30) = 2.30, which is below the 3.00 floor.
        $this->assertSame(3.00, DeliveryCostCalculator::calculate('bike', 1.0));
    }

    #[Test]
    public function it_prices_each_vehicle_type_differently(): void
    {
        $distance = 20.0;

        $bike = DeliveryCostCalculator::calculate('bike', $distance);
        $car = DeliveryCostCalculator::calculate('car', $distance);
        $pickup = DeliveryCostCalculator::calculate('pickup', $distance);

        $this->assertSame(8.00, $bike);    // 2.00 + 20 * 0.30
        $this->assertSame(15.50, $car);    // 3.50 + 20 * 0.60
        $this->assertSame(35.00, $pickup); // 10.00 + 20 * 1.25

        $this->assertLessThan($car, $bike, 'A bike should never cost more than a car.');
        $this->assertLessThan($pickup, $car, 'A car should never cost more than a pickup.');
    }

    #[Test]
    public function it_scales_every_price_by_the_fuel_adjustment(): void
    {
        Setting::set('fuel_adjustment', '1.50');
        Cache::flush();

        // (2.00 + 10 * 0.30) * 1.5 = 7.50
        $this->assertSame(7.50, DeliveryCostCalculator::calculate('bike', 10.0));
    }

    #[Test]
    public function it_rounds_to_two_decimal_places(): void
    {
        $cost = DeliveryCostCalculator::calculate('car', 7.77);

        $this->assertSame(round($cost, 2), $cost, 'Money must never carry more than 2dp.');
    }

    #[Test]
    public function it_measures_distance_between_two_points(): void
    {
        // Beirut to Tripoli is roughly 65km as the crow flies.
        $distance = DeliveryCostCalculator::calculateDistance(
            33.8938, 35.5018,  // Beirut
            34.4367, 35.8497   // Tripoli
        );

        $this->assertGreaterThan(60, $distance);
        $this->assertLessThan(75, $distance);
    }

    #[Test]
    public function the_distance_between_a_point_and_itself_is_zero(): void
    {
        $this->assertSame(
            0.0,
            DeliveryCostCalculator::calculateDistance(33.8938, 35.5018, 33.8938, 35.5018)
        );
    }

    #[Test]
    public function distance_is_the_same_in_both_directions(): void
    {
        $there = DeliveryCostCalculator::calculateDistance(33.8938, 35.5018, 34.4367, 35.8497);
        $back = DeliveryCostCalculator::calculateDistance(34.4367, 35.8497, 33.8938, 35.5018);

        $this->assertSame($there, $back);
    }

    #[Test]
    public function bikes_are_restricted_to_a_shorter_range_than_cars(): void
    {
        $this->assertSame(10, DeliveryCostCalculator::getMaxDistance('bike'));
        $this->assertSame(90, DeliveryCostCalculator::getMaxDistance('car'));
        $this->assertSame(90, DeliveryCostCalculator::getMaxDistance('pickup'));
    }

    #[Test]
    public function it_rejects_a_trip_beyond_the_vehicles_range(): void
    {
        $this->assertTrue(DeliveryCostCalculator::isWithinRange('bike', 9.9));
        $this->assertTrue(DeliveryCostCalculator::isWithinRange('bike', 10.0), 'The limit itself is in range.');
        $this->assertFalse(DeliveryCostCalculator::isWithinRange('bike', 10.1));
    }

    #[Test]
    public function an_unknown_vehicle_type_costs_nothing_rather_than_crashing(): void
    {
        // Every setting lookup misses and falls back to its default of 0.
        // This documents current behaviour: it is a silent zero, not an error.
        $this->assertSame(0.0, DeliveryCostCalculator::calculate('helicopter', 10.0));
    }
}
