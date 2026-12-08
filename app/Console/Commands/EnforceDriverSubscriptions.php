<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DriverSubscriptionService;
use Illuminate\Console\Command;

/**
 * Block drivers whose monthly fee is late.
 *
 * Runs daily. A driver past their due date stops being able to accept new
 * orders; orders they already hold are untouched, because those still have to
 * reach a client.
 *
 * What it deliberately does not do is touch `verified`. That flag means the
 * operator has seen their identity document, and a late payment is not a reason
 * to make someone prove who they are again — so the block is its own column,
 * and recording a payment lifts it on its own.
 *
 * Demo accounts are skipped: the public demo driver exists to be looked at, and
 * disabling it would leave the tour broken.
 */
class EnforceDriverSubscriptions extends Command
{
    protected $signature = 'drivers:enforce-subscriptions
                            {--dry-run : List who would be blocked without changing anything}';

    protected $description = 'Block drivers whose monthly subscription fee is overdue';

    public function handle(DriverSubscriptionService $subscriptions): int
    {
        $overdue = User::where('role', 'delivery')
            ->where('is_demo', false)
            ->whereNotNull('subscription_due_at')
            ->where('subscription_due_at', '<', now())
            ->whereNull('subscription_disabled_at')
            ->get();

        if ($overdue->isEmpty()) {
            $this->components->info('No driver is behind on the monthly fee.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $fee = $subscriptions->monthlyFee();

        foreach ($overdue as $driver) {
            $dueOn = $driver->subscription_due_at->format('j M Y');

            if ($dryRun) {
                $this->components->warn(sprintf('%s — due %s', $driver->name, $dueOn));

                continue;
            }

            $subscriptions->block($driver);

            Notification::create([
                // No sender: this is the scheduler, not the operator.
                'sender_id' => null,
                'receiver_id' => $driver->id,
                'type' => 'system',
                'title' => 'Monthly fee overdue',
                'message' => sprintf(
                    'Your $%s monthly fee was due on %s, so new orders cannot be accepted until it is paid. '.
                    'Finish any order you are already carrying. Pay the operator and your account is '.
                    'restored immediately — your verification is not affected.',
                    number_format($fee, 2),
                    $dueOn
                ),
            ]);

            AuditLogger::record('driver.subscription_overdue', $driver, [
                'subscription_disabled_at' => ['from' => null, 'to' => now()->toDateTimeString()],
                'due_on' => ['from' => null, 'to' => $dueOn],
            ], 'Monthly fee unpaid');

            $this->components->warn(sprintf('%s blocked — fee was due %s', $driver->name, $dueOn));
        }

        $this->components->info(sprintf(
            '%d driver%s %s behind on the monthly fee.',
            $overdue->count(),
            $overdue->count() === 1 ? '' : 's',
            $dryRun ? 'would be blocked; nothing was changed' : 'blocked'
        ));

        return self::SUCCESS;
    }
}
