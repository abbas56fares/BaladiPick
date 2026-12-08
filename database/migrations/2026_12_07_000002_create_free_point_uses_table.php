<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The record of each free order a shop placed.
     *
     * Every shop gets ten free orders a day. The allowance is deliberately not
     * a balance: there is nothing to top up and nothing to carry over, so
     * keeping it as a stored number would invite exactly the behaviour it is
     * meant to prevent — leaving it untouched for a week to collect seventy.
     * What is stored instead is the usage, and "how many are left today" is a
     * count of these rows.
     *
     * That also keeps `point_transactions` honest. A free order moves no
     * points, so it has no business in the ledger that explains a balance.
     *
     * `used_on` is a date rather than a timestamp because the question asked of
     * it is always "which day was this, for this shop" — and the day is the
     * shop owner's own, written in their timezone.
     */
    public function up(): void
    {
        Schema::create('free_point_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->onDelete('cascade');
            // Unique: one order can never consume two free uses, however many
            // times a cancel or an edit runs.
            $table->foreignId('order_id')->unique()->constrained()->onDelete('cascade');
            $table->date('used_on');
            $table->timestamp('refunded_at')->nullable()
                ->comment('Set when the order was cancelled; the use returns to that day');
            $table->timestamps();

            $table->index(['shop_id', 'used_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('free_point_uses');
    }
};
