<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Confirms that every setting the application reads exists.
     *
     * This seeder used to write a second, parallel set of pricing keys
     * (`*_base_cost`, `*_per_km_cost`, `shop_profit_percentage`,
     * `max_cancellation_count`, `cooldown_duration_hours`, `app_timezone`) that
     * no code ever read. It was dead configuration, and it misled anyone who
     * opened the seeder to find out how pricing worked. The live keys are
     * inserted by the migrations and are listed here so a missing one fails
     * loudly at seed time instead of silently defaulting at runtime.
     */
    public function run(): void
    {
        $required = [
            // Pricing — read by App\Services\DeliveryCostCalculator.
            'bike_base_fee', 'bike_rate_per_km', 'bike_min_charge', 'bike_max_distance',
            'car_base_fee', 'car_rate_per_km', 'car_min_charge', 'car_max_distance',
            'pickup_base_fee', 'pickup_rate_per_km', 'pickup_min_charge', 'pickup_max_distance',
            'fuel_adjustment',
            // Points and operations — read by PointsService, OperationsSnapshot
            // and DeliveryController.
            'point_price_usd', 'low_balance_threshold',
            'stuck_available_minutes', 'stuck_in_transit_minutes',
            'otp_lifetime_hours', 'max_cancellations_before_lockout',
            // What an order costs and what a driver pays — read by
            // FreePointAllowance and DriverSubscription.
            'free_points_per_day',
            'driver_subscription_usd', 'driver_subscription_days',
        ];

        $present = Setting::whereIn('key', $required)->pluck('key')->all();
        $missing = array_diff($required, $present);

        if ($missing !== []) {
            throw new \RuntimeException(
                'Settings missing from the database: '.implode(', ', $missing).
                '. Run `php artisan migrate` — these are inserted by migrations, not by this seeder.'
            );
        }
    }
}
