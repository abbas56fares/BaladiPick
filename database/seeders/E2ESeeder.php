<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class E2ESeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * The full data set the browser tests drive.
     *
     * `DatabaseSeeder` deliberately ships only the read-only demo accounts, so
     * the public deployment never carries a known password for an account that
     * can write. The end-to-end suite still needs real accounts — it creates
     * orders, accepts them and spends points, none of which a demo account may
     * do — so it seeds this chain instead.
     *
     * The order is load-bearing: `ShopSeeder` attaches its shops to `user_id`
     * 2 to 5, which only lines up when `UserSeeder` is the first thing to write
     * to an empty `users` table. `DemoSeeder` therefore has to run last.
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

        $this->command->info('End-to-end data seeded. Every account uses password123.');
    }
}
