<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Phase 5 — three read-only accounts so someone can look at all three roles
 * without registering.
 *
 * DemoReadOnly rejects every write these accounts attempt, which is what makes
 * them safe to share: whoever looks next finds them exactly as seeded.
 */
class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'demo.admin@baladipick.com'],
            [
                'name' => 'Demo Operator',
                'password' => bcrypt('demo-account-no-writes'),
                'phone' => '+961-1-000001',
                'role' => 'admin',
                'verified' => true,
                'is_demo' => true,
                'timezone' => 'Asia/Beirut',
            ]
        );

        $shopUser = User::updateOrCreate(
            ['email' => 'demo.shop@baladipick.com'],
            [
                'name' => 'Demo Shop Owner',
                'password' => bcrypt('demo-account-no-writes'),
                'phone' => '+961-1-000002',
                'role' => 'shop',
                'verified' => true,
                'is_demo' => true,
                'timezone' => 'Asia/Beirut',
            ]
        );

        $shop = Shop::updateOrCreate(
            ['user_id' => $shopUser->id],
            [
                'shop_name' => 'Demo Grocer, Hamra',
                'phone' => '+961-1-000002',
                'address' => 'Hamra Street, Beirut',
                'latitude' => 33.8975,
                'longitude' => 35.4823,
                'is_verified' => true,
            ]
        );

        // A demo shop with an empty balance would show the blocked state and
        // nothing else, so it is given one — through the ledger, like any other
        // credit, so the demo ledger is not empty either.
        // A freshly created row has no attribute set yet, so cast before comparing.
        if ((int) $shop->point_balance === 0) {
            app(PointsService::class)->topUp($shop, 180, $admin, 'DEMO-OPENING', 'Opening balance for the demo account');
        }

        User::updateOrCreate(
            ['email' => 'demo.driver@baladipick.com'],
            [
                'name' => 'Demo Driver',
                'password' => bcrypt('demo-account-no-writes'),
                'phone' => '+961-1-000003',
                'role' => 'delivery',
                'vehicle_type' => 'bike',
                'license_number' => 'DEMO-0001',
                'verified' => true,
                'is_demo' => true,
                'timezone' => 'Asia/Beirut',
            ]
        );
    }
}
