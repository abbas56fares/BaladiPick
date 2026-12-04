<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The questions the admin overview exists to answer: who is out of points, who
 * is waiting on a decision, and what is stuck.
 *
 * Kept out of the controller because the navigation also needs the counts, and
 * because "stuck" is a threshold the operator can change rather than a number
 * buried in a query.
 */
class OperationsSnapshot
{
    public function __construct(private readonly Carbon $from, private readonly Carbon $to) {}

    /** Defaults to the current calendar month, which is how top-ups are settled. */
    public static function forMonth(?Carbon $anchor = null): self
    {
        $anchor ??= now();

        return new self($anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth());
    }

    public static function forRange(Carbon $from, Carbon $to): self
    {
        return new self($from->copy()->startOfDay(), $to->copy()->endOfDay());
    }

    public function from(): Carbon
    {
        return $this->from;
    }

    public function to(): Carbon
    {
        return $this->to;
    }

    /** Points credited in the period — money actually received. */
    public function pointsSold(): int
    {
        return (int) PointTransaction::whereIn('reason', [PointTransaction::REASON_TOP_UP])
            ->whereBetween('created_at', [$this->from, $this->to])
            ->sum('points');
    }

    /** Points spent on deliveries in the period, net of refunds. */
    public function pointsConsumed(): int
    {
        $net = (int) PointTransaction::whereIn('reason', [PointTransaction::REASON_SPEND, PointTransaction::REASON_REFUND])
            ->whereBetween('created_at', [$this->from, $this->to])
            ->sum('points');

        return abs(min($net, 0));
    }

    /** Points credited for the period in the previous month, for comparison. */
    public function pointsSoldPreviousPeriod(): int
    {
        $length = $this->from->diffInDays($this->to) + 1;

        return (int) PointTransaction::where('reason', PointTransaction::REASON_TOP_UP)
            ->whereBetween('created_at', [
                $this->from->copy()->subDays($length),
                $this->from->copy()->subSecond(),
            ])
            ->sum('points');
    }

    /** Everything still sitting in shop balances, sold but not yet used. */
    public function pointsOutstanding(): int
    {
        return (int) Shop::sum('point_balance');
    }

    /**
     * Shops at or below the low-balance threshold, worst first. These are the
     * accounts about to stop being able to create orders.
     */
    public function lowBalanceShops(): Collection
    {
        return Shop::with('user')
            ->lowBalance($this->lowBalanceThreshold())
            ->orderBy('point_balance')
            ->get();
    }

    public function lowBalanceThreshold(): int
    {
        return (int) Setting::get('low_balance_threshold', 20);
    }

    /** Accounts of either kind waiting for a verification decision. */
    public function verificationQueue(): Collection
    {
        return User::whereIn('role', ['shop', 'delivery'])
            ->where('verified', false)
            ->where('is_demo', false)
            ->with('shop')
            ->orderBy('created_at')
            ->get();
    }

    /** Drivers currently locked out by the cancellation cooldown. */
    public function driversOnCooldown(): Collection
    {
        return User::where('role', 'delivery')
            ->whereNotNull('cooldown_all_until')
            ->where('cooldown_all_until', '>', now())
            ->orderByDesc('cooldown_all_until')
            ->get();
    }

    /**
     * Orders that have been in one state longer than the operator's threshold
     * for it. Waiting-for-a-driver and in-transit have separate thresholds
     * because they mean different things.
     */
    public function stuckOrders(): Collection
    {
        $availableCutoff = now()->subMinutes((int) Setting::get('stuck_available_minutes', 45));
        $transitCutoff = now()->subMinutes((int) Setting::get('stuck_in_transit_minutes', 120));

        return Order::with(['shop', 'delivery'])
            ->where(function ($query) use ($availableCutoff) {
                $query->where('status', 'available')->where('created_at', '<=', $availableCutoff);
            })
            ->orWhere(function ($query) use ($transitCutoff) {
                $query->where('status', 'in_transit')->where('qr_verified_at', '<=', $transitCutoff);
            })
            ->orderBy('created_at')
            ->get();
    }

    /** Counts that belong on the overview but are not the headline. */
    public function counts(): array
    {
        return [
            'shops' => Shop::count(),
            'drivers' => User::where('role', 'delivery')->count(),
            'orders_in_period' => Order::whereBetween('created_at', [$this->from, $this->to])->count(),
            'delivered_in_period' => Order::where('status', 'delivered')
                ->whereBetween('created_at', [$this->from, $this->to])->count(),
            'cancelled_in_period' => Order::where('status', 'cancelled')
                ->whereBetween('created_at', [$this->from, $this->to])->count(),
            'open_orders' => Order::whereIn('status', ['available', 'pending', 'in_transit'])->count(),
        ];
    }

    /**
     * Delivery fees earned by drivers in the period that no payout covers yet —
     * the money owed out, as opposed to the points taken in.
     */
    public function unpaidDriverFees(): float
    {
        return (float) Order::where('status', 'delivered')
            ->whereBetween('delivery_verified_at', [$this->from, $this->to])
            ->sum('delivery_cost');
    }
}
