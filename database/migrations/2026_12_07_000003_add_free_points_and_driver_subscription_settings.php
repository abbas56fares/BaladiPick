<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The settings behind the two changes to how the platform charges.
 *
 * An order now costs one point whatever it is worth, with a daily free
 * allowance on top; and a driver pays a monthly fee to keep an active account.
 * Both numbers are settings rather than constants so the operator can change
 * them from the settings screen without a deploy.
 *
 * Inserted here rather than in `SettingsSeeder`, which only asserts that the
 * keys exist — see its docblock.
 */
return new class extends Migration
{
    private array $settings = [
        ['free_points_per_day', '10', 'Free orders each shop may place per day; unused ones are not carried over'],
        ['driver_subscription_usd', '10.00', 'What a driver pays per month to keep accepting orders (USD)'],
        ['driver_subscription_days', '30', 'Length of a driver subscription period in days'],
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
