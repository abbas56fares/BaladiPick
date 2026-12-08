<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The only thing that may change a shop's point balance.
 *
 * Every change is a ledger row plus a matching update to the cached
 * `shops.point_balance`, written inside one transaction under a row lock. The
 * cached column is never the source of truth: `recompute()` can always rebuild
 * it from the ledger.
 */
class PointsService
{
    /**
     * What one order costs, whatever it is worth.
     *
     * A point used to be a dollar of delivery fee, so a long delivery cost more
     * points than a short one. It no longer is: the delivery fee is cash the
     * client hands the driver and never passes through the platform, so there
     * is nothing for a point to be a dollar *of*. A point is now simply the
     * right to place an order, and every order costs exactly one — which is
     * also the only pricing a shop owner can work out in their head.
     *
     * Shops get `free_points_per_day` orders a day before this is charged at
     * all; see App\Services\FreePointAllowance.
     */
    public const POINTS_PER_ORDER = 1;

    public static function perOrder(): int
    {
        return self::POINTS_PER_ORDER;
    }

    /** Credit points after an external payment. */
    public function topUp(Shop $shop, int $points, ?User $by = null, ?string $reference = null, ?string $note = null): PointTransaction
    {
        if ($points <= 0) {
            throw new RuntimeException('A top-up must add at least one point.');
        }

        return $this->write($shop, $points, PointTransaction::REASON_TOP_UP, $by, null, $reference, $note);
    }

    /**
     * Debit points for an order. Throws InsufficientPointsException rather than
     * letting the balance go negative — the caller turns that into a message.
     */
    public function spend(Shop $shop, int $points, Order $order, ?User $by = null): PointTransaction
    {
        if ($points <= 0) {
            throw new RuntimeException('A spend must remove at least one point.');
        }

        return $this->write($shop, -$points, PointTransaction::REASON_SPEND, $by, $order, null, 'Order #'.$order->id);
    }

    /** Return points for an order that will not be delivered. */
    public function refund(Shop $shop, int $points, Order $order, ?User $by = null, ?string $note = null): PointTransaction
    {
        if ($points <= 0) {
            throw new RuntimeException('A refund must return at least one point.');
        }

        return $this->write($shop, $points, PointTransaction::REASON_REFUND, $by, $order, null, $note ?? 'Refund for order #'.$order->id);
    }

    /** An operator correction in either direction. The note is mandatory. */
    public function adjust(Shop $shop, int $points, string $note, ?User $by = null): PointTransaction
    {
        if ($points === 0) {
            throw new RuntimeException('An adjustment of zero points changes nothing.');
        }

        if (trim($note) === '') {
            throw new RuntimeException('An adjustment needs a reason.');
        }

        return $this->write($shop, $points, PointTransaction::REASON_ADJUSTMENT, $by, null, null, $note);
    }

    /**
     * Points still outstanding on an order: what was spent, less anything
     * already refunded. Zero once an order has been fully refunded, so calling
     * refund twice cannot pay out twice.
     */
    public function refundableFor(Order $order): int
    {
        $net = (int) PointTransaction::where('order_id', $order->id)->sum('points');

        return $net < 0 ? abs($net) : 0;
    }

    /** The balance a shop would have if the ledger were replayed from zero. */
    public function recompute(Shop $shop): int
    {
        return (int) PointTransaction::where('shop_id', $shop->id)->sum('points');
    }

    /** True when the cached balance and the ledger disagree. */
    public function isDrifted(Shop $shop): bool
    {
        return $this->recompute($shop) !== (int) $shop->point_balance;
    }

    /**
     * Append one row and move the cached balance with it.
     *
     * The shop row is locked for the duration, so two orders placed at the same
     * moment cannot both spend the last point.
     */
    private function write(
        Shop $shop,
        int $points,
        string $reason,
        ?User $by,
        ?Order $order,
        ?string $reference,
        ?string $note
    ): PointTransaction {
        return DB::transaction(function () use ($shop, $points, $reason, $by, $order, $reference, $note) {
            /** @var Shop $locked */
            $locked = Shop::where('id', $shop->id)->lockForUpdate()->firstOrFail();

            $balanceAfter = (int) $locked->point_balance + $points;

            if ($balanceAfter < 0) {
                throw new InsufficientPointsException(
                    (int) $locked->point_balance,
                    abs($points)
                );
            }

            // Deliberately not mass-assigned: `point_balance` is not fillable,
            // so nothing but this service can move it.
            $locked->point_balance = $balanceAfter;
            $locked->save();

            $transaction = PointTransaction::create([
                'shop_id' => $locked->id,
                'user_id' => $by?->id,
                'order_id' => $order?->id,
                'points' => $points,
                'balance_after' => $balanceAfter,
                'reason' => $reason,
                'reference' => $reference,
                'note' => $note,
            ]);

            // Keep the caller's instance in step with what was just written.
            $shop->point_balance = $balanceAfter;
            $shop->syncOriginalAttribute('point_balance');

            return $transaction;
        });
    }
}
