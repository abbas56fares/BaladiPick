<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderLog;
use App\Models\Payment;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 6 — put the shared demo accounts back the way they were.
 *
 * DemoReadOnly already blocks demo writes, so in normal use nothing drifts.
 * This exists for the cases it cannot cover: data created before an account was
 * flagged as a demo, a seeding mistake, or a deliberate reset before showing
 * the app to someone.
 *
 * It touches nothing that is not a demo account.
 */
class ResetDemoData extends Command
{
    protected $signature = 'demo:reset {--balance=180 : Points each demo shop is left holding}';

    protected $description = 'Restore the read-only demo accounts to a clean, presentable state';

    public function handle(PointsService $points): int
    {
        $demoUsers = User::where('is_demo', true)->get();

        if ($demoUsers->isEmpty()) {
            $this->components->error('There are no demo accounts. Run `php artisan db:seed --class=DemoSeeder` first.');

            return self::FAILURE;
        }

        $balance = max(1, (int) $this->option('balance'));
        $operator = $demoUsers->firstWhere('role', 'admin') ?? $demoUsers->first();

        DB::transaction(function () use ($demoUsers, $balance, $points, $operator) {
            $userIds = $demoUsers->pluck('id');
            $shopIds = Shop::whereIn('user_id', $userIds)->pluck('id');

            // Orders a demo account is on either side of. Deleted rather than
            // cancelled, so the demo always opens on the same picture.
            $orderIds = Order::whereIn('shop_id', $shopIds)
                ->orWhereIn('delivery_id', $userIds)
                ->pluck('id');

            PointTransaction::whereIn('order_id', $orderIds)->delete();
            OrderLog::whereIn('order_id', $orderIds)->delete();
            Payment::whereIn('order_id', $orderIds)->delete();
            Order::whereIn('id', $orderIds)->delete();

            $this->components->twoColumnDetail('Orders removed', (string) $orderIds->count());

            // Cooldowns and cancellation counts a visitor may have triggered
            // before the account was flagged.
            User::whereIn('id', $userIds)->update([
                'cooldown_all_until' => null,
                'cancellation_count' => 0,
                'verified' => true,
            ]);

            foreach (Shop::whereIn('id', $shopIds)->get() as $shop) {
                PointTransaction::where('shop_id', $shop->id)->delete();
                $shop->point_balance = 0;
                $shop->save();

                // Re-credited through the ledger, so the demo ledger is not
                // empty and the balance it shows is explainable.
                $points->topUp($shop, $balance, $operator, 'DEMO-RESET', 'Demo account reset');

                $this->components->twoColumnDetail($shop->shop_name, $balance.' points');
            }
        });

        $this->components->info('Demo accounts reset.');

        return self::SUCCESS;
    }
}
