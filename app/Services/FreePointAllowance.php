<?php

namespace App\Services;

use App\Models\FreePointUse;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shop;

/**
 * The ten free orders a shop gets each day.
 *
 * An allowance, not a balance. Whatever is unused at the end of the shop's day
 * is gone: five left on Monday does not make fifteen on Tuesday, because a
 * balance that accumulates would mean a shop could place a hundred free orders
 * by waiting ten days, and the free tier exists to let a small shop trade, not
 * to be banked.
 *
 * So nothing is stored as a number. `free_point_uses` records the orders that
 * were free, and "how many are left" is a count of today's rows — a question
 * that cannot drift out of step with the orders that answer it.
 *
 * The day is the shop owner's own. `SetTimezoneMiddleware` has already pinned
 * the application timezone to theirs by the time a request reaches here, so
 * `now()` is their local clock and midnight is their midnight.
 */
class FreePointAllowance
{
    /** Free orders a day when the setting is missing. */
    public const DEFAULT_DAILY_LIMIT = 10;

    /** The allowance, per shop per day. */
    public function dailyLimit(): int
    {
        return (int) Setting::get('free_points_per_day', self::DEFAULT_DAILY_LIMIT);
    }

    /** Free orders this shop has placed today and not had returned. */
    public function usedToday(Shop $shop): int
    {
        return FreePointUse::where('shop_id', $shop->id)
            ->whereDate('used_on', now()->toDateString())
            ->whereNull('refunded_at')
            ->count();
    }

    /** Free orders this shop can still place today. */
    public function remainingToday(Shop $shop): int
    {
        return max($this->dailyLimit() - $this->usedToday($shop), 0);
    }

    public function hasFreeOrderToday(Shop $shop): bool
    {
        return $this->remainingToday($shop) > 0;
    }

    /**
     * Spend one of today's free orders.
     *
     * The caller must already hold the shop row lock — `ShopController` takes it
     * for both the free and the paid path, so two orders placed at the same
     * instant cannot both take the tenth free use.
     */
    public function consume(Shop $shop, Order $order): FreePointUse
    {
        return FreePointUse::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'used_on' => now()->toDateString(),
        ]);
    }

    /**
     * Give the free use back, because the order will not be delivered.
     *
     * The row is marked rather than deleted, for the same reason a refunded
     * point is an opposing ledger entry rather than an erased one: what happened
     * should still be legible afterwards.
     *
     * Returns true when something was actually released, so a caller can tell
     * the shop which of the two things happened. Already-returned and paid
     * orders both answer false.
     */
    public function release(Order $order): bool
    {
        $use = FreePointUse::where('order_id', $order->id)->whereNull('refunded_at')->first();

        if (! $use) {
            return false;
        }

        $use->forceFill(['refunded_at' => now()])->save();

        return true;
    }

    /** Whether this order was placed with a free use rather than a bought point. */
    public function wasFree(Order $order): bool
    {
        return FreePointUse::where('order_id', $order->id)->exists();
    }
}
