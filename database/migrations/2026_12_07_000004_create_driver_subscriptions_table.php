<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drivers pay a monthly fee to keep an active account.
 *
 * The delivery fee used to be money the platform owed the driver, settled
 * through `driver_payouts`. It is not any more: the client hands the fee to the
 * driver in cash, so nothing is owed in that direction. What the platform earns
 * from a driver is this subscription instead — $10 a month, first due thirty
 * days after their identity document is verified, so the first month of work
 * is free.
 *
 * Append-only, like `point_transactions`: one row per period paid, never
 * edited. `users.subscription_due_at` is the cached "when is the next one due",
 * rebuildable from the latest row's `period_end`.
 *
 * `subscription_disabled_at` is a separate flag from `verified` on purpose.
 * `verified` means "the operator has seen their ID", and overloading it to also
 * mean "they are behind on the fee" would force a second identity check every
 * time someone paid late.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->onDelete('set null');
            $table->decimal('amount', 8, 2);
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('paid_at');
            $table->string('reference')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'period_end']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('subscription_due_at')->nullable()->after('terms_accepted_at')
                ->comment('When the next monthly fee is due; null until the driver is verified');
            $table->timestamp('subscription_disabled_at')->nullable()->after('subscription_due_at')
                ->comment('Set when the fee went unpaid; blocks accepting orders without touching verification');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_subscriptions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['subscription_due_at', 'subscription_disabled_at']);
        });
    }
};
