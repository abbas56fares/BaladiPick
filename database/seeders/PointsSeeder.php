<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Gives the seeded shops an opening balance and charges the orders the
 * OrderSeeder created, so a freshly seeded database shows a working points
 * system rather than four accounts at zero.
 *
 * Deliberately uneven: one shop is left near zero and one at zero, because the
 * admin overview exists to surface exactly those two cases.
 */
class PointsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $points = app(PointsService::class);
        $operator = User::where('role', 'admin')->where('is_demo', false)->first();

        // Deliberate spread: healthy, healthy, nearly empty, empty.
        $openingBalances = [250, 300, 60, 40];

        Shop::orderBy('id')->get()->each(function (Shop $shop, int $index) use ($points, $operator, $openingBalances) {
            $opening = $openingBalances[$index] ?? 150;

            if ((int) $shop->point_balance === 0) {
                $points->topUp($shop, $opening, $operator, 'SEED-'.str_pad((string) $shop->id, 4, '0', STR_PAD_LEFT), 'Opening balance');
            }

            // Charge the seeded orders so the ledger lines up with the orders
            // that already exist.
            $shop->orders()->whereDoesntHave('pointTransactions')->get()->each(function (Order $order) use ($points, $shop) {
                $cost = PointsService::costOf((float) $order->delivery_cost);

                if ($cost > 0 && $shop->canAfford($cost)) {
                    $points->spend($shop, $cost, $order, $shop->user);
                }

                // A cancelled order gets its charge back, the same way the
                // application does it.
                if ($order->status === 'cancelled') {
                    $refundable = $points->refundableFor($order);

                    if ($refundable > 0) {
                        $points->refund($shop, $refundable, $order, $shop->user, 'Seeded cancellation');
                    }
                }
            });
        });
    }
}
