<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Pricing, points and the operational thresholds.
 *
 * Pricing is money, so a change is recorded with its old and new value — who
 * raised the per-km rate and from what used to be unanswerable.
 */
class AdminSettingsController extends Controller
{
    /**
     * Grouped for the screen. The keys are exactly the ones
     * DeliveryCostCalculator and OperationsSnapshot read — there is no second,
     * parallel set any more.
     */
    private const GROUPS = [
        'Bike' => ['bike_base_fee', 'bike_rate_per_km', 'bike_min_charge', 'bike_max_distance'],
        'Car' => ['car_base_fee', 'car_rate_per_km', 'car_min_charge', 'car_max_distance'],
        'Pickup' => ['pickup_base_fee', 'pickup_rate_per_km', 'pickup_min_charge', 'pickup_max_distance'],
        'Across all vehicles' => ['fuel_adjustment'],
        'Points' => ['point_price_usd', 'low_balance_threshold', 'free_points_per_day'],
        'Drivers' => ['driver_subscription_usd', 'driver_subscription_days'],
        'Operations' => ['stuck_available_minutes', 'stuck_in_transit_minutes', 'otp_lifetime_hours', 'max_cancellations_before_lockout'],
    ];

    private const RULES = [
        'bike_base_fee' => 'required|numeric|min:0',
        'bike_rate_per_km' => 'required|numeric|min:0',
        'bike_min_charge' => 'required|numeric|min:0',
        'bike_max_distance' => 'required|numeric|min:1',
        'car_base_fee' => 'required|numeric|min:0',
        'car_rate_per_km' => 'required|numeric|min:0',
        'car_min_charge' => 'required|numeric|min:0',
        'car_max_distance' => 'required|numeric|min:1',
        'pickup_base_fee' => 'required|numeric|min:0',
        'pickup_rate_per_km' => 'required|numeric|min:0',
        'pickup_min_charge' => 'required|numeric|min:0',
        'pickup_max_distance' => 'required|numeric|min:1',
        'fuel_adjustment' => 'required|numeric|min:0.1|max:5',
        'point_price_usd' => 'required|numeric|min:0.01|max:1000',
        'low_balance_threshold' => 'required|integer|min:0|max:10000',
        // A free allowance of zero is legitimate — it turns the free tier off.
        'free_points_per_day' => 'required|integer|min:0|max:1000',
        'driver_subscription_usd' => 'required|numeric|min:0|max:10000',
        'driver_subscription_days' => 'required|integer|min:1|max:365',
        'stuck_available_minutes' => 'required|integer|min:5|max:1440',
        'stuck_in_transit_minutes' => 'required|integer|min:5|max:1440',
        'otp_lifetime_hours' => 'required|integer|min:1|max:168',
        'max_cancellations_before_lockout' => 'required|integer|min:1|max:100',
    ];

    public function index()
    {
        return view('admin.settings', [
            'settings' => Setting::all()->keyBy('key'),
            'groups' => self::GROUPS,
            'history' => AuditLog::with('user')
                ->where('action', 'settings.update')
                ->latest()
                ->take(10)
                ->get(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate(self::RULES);

        $changes = [];

        foreach ($validated as $key => $value) {
            $current = Setting::where('key', $key)->value('value');

            // Compared loosely on purpose: "2.00" and "2" are the same price.
            if ($current !== null && (float) $current === (float) $value) {
                continue;
            }

            Setting::set($key, (string) $value);
            $changes[$key] = ['from' => $current, 'to' => (string) $value];
        }

        // Setting::get caches each key for an hour; a price change has to be
        // visible on the next order, not the next hour.
        foreach (array_keys(self::RULES) as $key) {
            Cache::forget("setting_{$key}");
        }

        if ($changes === []) {
            return back()->with('success', 'Nothing changed.');
        }

        AuditLogger::record('settings.update', null, $changes);

        return back()->with('success', count($changes).' setting'.(count($changes) === 1 ? '' : 's').' updated.');
    }
}
