<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OrderSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed orders table with 3 orders per shop (bike, car, pickup).
     */
    public function run(): void
    {
        // Client delivery locations in Lebanon
        $deliveryLocations = [
            [
                'client_name' => 'John Anderson',
                'client_phone' => '+961-3-111111',
                'latitude' => 33.8652,
                'longitude' => 35.4832,
                'address' => 'Ras Beirut',
            ],
            [
                'client_name' => 'Layla Hassan',
                'client_phone' => '+961-3-222222',
                'latitude' => 33.8742,
                'longitude' => 35.4903,
                'address' => 'Downtown Beirut',
            ],
            [
                'client_name' => 'Amira Al-Khaled',
                'client_phone' => '+961-3-333333',
                'latitude' => 33.8512,
                'longitude' => 35.5023,
                'address' => 'Verdun Street',
            ],
        ];

        $shops = Shop::all();
        $drivers = User::where('role', 'delivery')->where('is_demo', false)->get();

        foreach ($shops as $shop) {
            // Create 3 orders per shop (one for each vehicle type: bike, car, pickup)
            $vehicleTypes = ['bike', 'car', 'pickup'];
            $orders = [
                [
                    'vehicle_type' => 'bike',
                    'contents' => 'Small package - Coffee & Pastries',
                    'price' => 15.00,
                    'distance' => 2.5,
                    'cost' => 3.00,
                    'profit' => 1.50,
                ],
                [
                    'vehicle_type' => 'car',
                    'contents' => 'Medium order - Lunch delivery',
                    'price' => 45.00,
                    'distance' => 5.8,
                    'cost' => 6.50,
                    'profit' => 3.25,
                ],
                [
                    'vehicle_type' => 'pickup',
                    'contents' => 'Large catering order - Party supplies',
                    'price' => 120.00,
                    'distance' => 12.3,
                    'cost' => 15.00,
                    'profit' => 7.50,
                ],
            ];

            /*
             * A spread of states rather than twelve identical "available"
             * orders. The admin overview exists to surface what needs a human,
             * and a seeded database where every order is stuck makes that
             * screen look broken rather than useful.
             *
             * Keyed by the shop's position so the four shops differ from each
             * other: delivered, in transit, waiting, and one genuinely stale.
             */
            $states = match ($shop->id % 4) {
                0 => ['delivered', 'delivered', 'available'],
                1 => ['delivered', 'in_transit', 'available'],
                2 => ['delivered', 'pending', 'stale'],
                default => ['in_transit', 'available', 'cancelled'],
            };

            foreach ($orders as $index => $orderData) {
                $deliveryLocation = $deliveryLocations[$index];
                $state = $states[$index];
                $driver = $drivers->firstWhere('vehicle_type', $orderData['vehicle_type']);

                // "stale" is a waiting order old enough to trip the stuck
                // threshold, so the overview has exactly one thing to show.
                $createdAt = match ($state) {
                    'delivered' => now()->subDays(2 + $index),
                    'in_transit' => now()->subHours(1),
                    'pending' => now()->subMinutes(25),
                    'stale' => now()->subHours(4),
                    'cancelled' => now()->subDays(1),
                    default => now()->subMinutes(8 + ($index * 5)),
                };

                $status = $state === 'stale' ? 'available' : $state;
                $assigned = in_array($status, ['pending', 'in_transit', 'delivered'], true);

                $order = Order::create([
                    'shop_id' => $shop->id,
                    'delivery_id' => $assigned ? $driver?->id : null,
                    'client_name' => $deliveryLocation['client_name'],
                    'client_phone' => $deliveryLocation['client_phone'],
                    'client_lat' => $deliveryLocation['latitude'],
                    'client_lng' => $deliveryLocation['longitude'],
                    'shop_lat' => $shop->latitude,
                    'shop_lng' => $shop->longitude,
                    'order_contents' => $orderData['contents'],
                    'order_price' => $orderData['price'],
                    'distance_km' => $orderData['distance'],
                    'vehicle_type' => $orderData['vehicle_type'],
                    'delivery_cost' => $orderData['cost'],
                    'profit' => $orderData['profit'],
                    'status' => $status,
                    'qr_code' => $assigned ? 'ORDER-'.$shop->id.'-'.$index.'-'.uniqid() : null,
                    'qr_verified' => in_array($status, ['in_transit', 'delivered'], true),
                    'qr_verified_at' => in_array($status, ['in_transit', 'delivered'], true)
                        ? $createdAt->copy()->addMinutes(20)
                        : null,
                    // Only hashes are ever stored. A seeder that wrote a
                    // readable code would undo the point of hashing them.
                    'delivery_otp' => $status === 'in_transit'
                        ? Hash::make(str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT))
                        : null,
                    'delivery_otp_expires_at' => $status === 'in_transit' ? now()->addHours(24) : null,
                    'delivery_verified' => $status === 'delivered',
                    'delivery_verified_at' => $status === 'delivered'
                        ? $createdAt->copy()->addMinutes(55)
                        : null,
                ]);

                $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

                OrderLog::create([
                    'order_id' => $order->id,
                    'changed_by' => $shop->user_id,
                    'status' => 'available',
                    'note' => 'Order created',
                ]);

                if ($assigned) {
                    OrderLog::create([
                        'order_id' => $order->id,
                        'changed_by' => $driver?->id,
                        'status' => 'pending',
                        'note' => 'Order accepted by delivery',
                    ]);
                }

                if ($status === 'cancelled') {
                    OrderLog::create([
                        'order_id' => $order->id,
                        'changed_by' => $shop->user_id,
                        'status' => 'cancelled',
                        'note' => 'Order cancelled by shop',
                    ]);
                }
            }
        }
    }
}
