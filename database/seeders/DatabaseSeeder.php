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
     * Creates:
     * - 1 admin, 4 shops in Lebanon, 3 drivers (bike, car, pickup)
     * - 12 orders, 3 per shop, one for each vehicle type
     * - opening point balances and the ledger rows that explain them
     * - 3 read-only demo accounts, one per role
     *
     * SettingsSeeder runs first and asserts the settings the migrations insert
     * are present, because everything after it prices orders.
     */
    public function run(): void
    {
        $this->call([
            SettingsSeeder::class,
            UserSeeder::class,
            ShopSeeder::class,
            OrderSeeder::class,
            PointsSeeder::class,
            DemoSeeder::class,
        ]);

        $this->command->info('Database seeded. Every account uses password123; the demo accounts are read-only.');
    }
}
