<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The thresholds the admin area needs. These are the live keys — the parallel
 * set `SettingsSeeder` used to write was never read by any code and is removed
 * in the same change.
 */
return new class extends Migration
{
    private array $settings = [
        ['point_price_usd', '1.00', 'What one order point costs a shop (USD)'],
        ['low_balance_threshold', '20', 'A balance at or below this many points is flagged on the admin overview'],
        ['stuck_available_minutes', '45', 'An order waiting this long for a driver is flagged as stuck'],
        ['stuck_in_transit_minutes', '120', 'An order in transit this long is flagged as stuck'],
        ['otp_lifetime_hours', '24', 'How long a delivery OTP stays valid after pickup'],
        ['max_cancellations_before_lockout', '5', 'Cancellations before a driver needs an operator to release them'],
    ];

    public function up(): void
    {
        foreach ($this->settings as [$key, $value, $description]) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'description' => $description, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_column($this->settings, 0))->delete();
    }
};
