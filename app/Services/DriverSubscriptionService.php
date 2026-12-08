<?php

namespace App\Services;

use App\Models\DriverSubscription;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The monthly fee a driver pays to keep accepting orders.
 *
 * The only thing that may move `users.subscription_due_at` or
 * `subscription_disabled_at`, in the same spirit as `PointsService` owning
 * `shops.point_balance`: every change is a row in `driver_subscriptions` plus
 * the cached date moving with it, inside one transaction under a row lock.
 *
 * Why the fee exists at all: the delivery fee is now cash the client hands the
 * driver, so the platform no longer sits between them taking a cut. This is
 * what the driver pays for the platform instead.
 */
class DriverSubscriptionService
{
    /** Fee and period when the settings are missing. */
    public const DEFAULT_MONTHLY_USD = 10.00;

    public const DEFAULT_PERIOD_DAYS = 30;

    public function monthlyFee(): float
    {
        return (float) Setting::get('driver_subscription_usd', self::DEFAULT_MONTHLY_USD);
    }

    public function periodDays(): int
    {
        return (int) Setting::get('driver_subscription_days', self::DEFAULT_PERIOD_DAYS);
    }

    /**
     * Start the clock, because the operator has just verified this driver.
     *
     * Thirty days from verification rather than from registration: the waiting
     * time for an operator to look at an identity document is not something a
     * driver should pay for, and verification is the moment they can first
     * earn.
     *
     * Idempotent — re-verifying an account that already has a due date leaves
     * it where it is, so a second click cannot grant another free month.
     */
    public function start(User $driver): void
    {
        $this->assertDriver($driver);

        if ($driver->subscription_due_at !== null) {
            return;
        }

        $driver->forceFill([
            'subscription_due_at' => now()->addDays($this->periodDays()),
            'subscription_disabled_at' => null,
        ])->save();
    }

    public function isOverdue(User $driver): bool
    {
        return $driver->subscription_due_at !== null
            && $driver->subscription_due_at->isPast();
    }

    /** True when the unpaid fee is what is stopping this driver working. */
    public function isBlocked(User $driver): bool
    {
        return $driver->subscription_disabled_at !== null;
    }

    /**
     * Whole days until the next fee is due. Negative once it is late, null for
     * a driver whose clock has not started.
     */
    public function daysUntilDue(User $driver): ?int
    {
        if ($driver->subscription_due_at === null) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($driver->subscription_due_at->startOfDay(), false);
    }

    /**
     * Block a driver whose fee is late.
     *
     * Deliberately does not touch `verified`: their identity is still verified,
     * they simply owe money, and paying should put them straight back to work
     * without a second identity check.
     */
    public function block(User $driver): void
    {
        $this->assertDriver($driver);

        if ($this->isBlocked($driver)) {
            return;
        }

        $driver->forceFill(['subscription_disabled_at' => now()])->save();
    }

    /**
     * Record a month received, and push the due date out by one period.
     *
     * Measured from the later of the current due date and today, so a driver
     * who pays early keeps the time they already had, and one who pays three
     * weeks late does not get a period that is already half spent.
     */
    public function recordPayment(
        User $driver,
        ?User $by = null,
        ?string $reference = null,
        ?string $note = null,
        ?float $amount = null,
    ): DriverSubscription {
        $this->assertDriver($driver);

        $amount ??= $this->monthlyFee();

        if ($amount <= 0) {
            throw new RuntimeException('A subscription payment must be more than zero.');
        }

        return DB::transaction(function () use ($driver, $by, $reference, $note, $amount) {
            /** @var User $locked */
            $locked = User::where('id', $driver->id)->lockForUpdate()->firstOrFail();

            $start = $this->periodStartFor($locked);
            $end = $start->copy()->addDays($this->periodDays());

            $subscription = DriverSubscription::create([
                'user_id' => $locked->id,
                'recorded_by' => $by?->id,
                'amount' => $amount,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'paid_at' => now(),
                'reference' => $reference,
                'note' => $note,
            ]);

            $locked->forceFill([
                'subscription_due_at' => $end,
                // Paying is all it takes to work again.
                'subscription_disabled_at' => null,
            ])->save();

            // Keep the caller's instance in step with what was just written.
            $driver->subscription_due_at = $end;
            $driver->subscription_disabled_at = null;
            $driver->syncOriginalAttributes(['subscription_due_at', 'subscription_disabled_at']);

            return $subscription;
        });
    }

    /** What this driver has paid, newest first. */
    public function history(User $driver, int $limit = 12)
    {
        return DriverSubscription::where('user_id', $driver->id)
            ->with('recordedBy')
            ->latest('period_end')
            ->take($limit)
            ->get();
    }

    public function totalPaid(User $driver): float
    {
        return (float) DriverSubscription::where('user_id', $driver->id)->sum('amount');
    }

    /**
     * Where the period being paid for starts: today for a driver who is late,
     * the existing due date for one who is paying ahead.
     */
    private function periodStartFor(User $driver): Carbon
    {
        $due = $driver->subscription_due_at;

        return $due !== null && $due->isFuture() ? $due->copy() : now();
    }

    private function assertDriver(User $user): void
    {
        if (! $user->isDelivery()) {
            throw new RuntimeException('Only a driver has a subscription.');
        }
    }
}
