<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Creates the three read-only demo accounts, one per role, and nothing
     * else. `UserSeeder` and `ShopSeeder` are commented out deliberately: they
     * ship eight accounts that all share the password `password123`, which is
     * fine on a laptop and unacceptable on a public deployment.
     *
     * With those two off, `OrderSeeder` and `PointsSeeder` have nothing to work
     * on — `Shop::all()` is empty and there is no non-demo admin to record the
     * opening balances — so they are no-ops rather than failures. They stay in
     * the list so that re-enabling the two accounts seeders restores the whole
     * data set in one edit.
     *
     * The browser tests need real accounts; they seed `E2ESeeder` instead.
     *
     * SettingsSeeder runs first and asserts the settings the migrations insert
     * are present, because everything after it prices orders.
     */
    public function run(): void
    {
        $this->call([
            SettingsSeeder::class,
            // UserSeeder::class,
            // ShopSeeder::class,
            OrderSeeder::class,
            PointsSeeder::class,
            DemoSeeder::class,
        ]);

        $this->command->info('Database seeded. The demo accounts are read-only.');
    }
}
