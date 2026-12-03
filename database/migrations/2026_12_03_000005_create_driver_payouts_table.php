<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Points come in from shops; delivery fees are owed out to drivers. Nothing
 * tracked the second half. A payout covers a period and the orders delivered
 * inside it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('paid_by')->nullable()->constrained('users')->onDelete('set null');
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('orders_count');
            $table->decimal('amount', 10, 2);
            $table->string('reference')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_payouts');
    }
};
