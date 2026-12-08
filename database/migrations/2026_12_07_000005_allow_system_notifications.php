<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Let a notification come from the platform rather than from a person.
 *
 * `notifications.type` has always had a `system` value, but `sender_id` was
 * required and constrained to `users` — so a "system" notification still had to
 * be attributed to somebody. The scheduled commands have no operator behind
 * them: `drivers:enforce-subscriptions` runs at night and tells a driver their
 * fee is late, and naming the operator as the sender of that would be a small
 * lie in the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('sender_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        /*
         * Not reversible in place: rows written by the scheduler have no sender
         * to restore, and inventing one would be worse than leaving the column
         * nullable. Delete those rows first if the column must be tightened.
         */
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('sender_id')->nullable(false)->change();
        });
    }
};
