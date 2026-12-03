<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prepaid order points. `shops.point_balance` is a cache of the ledger below —
 * it is only ever written by PointsService, inside the same transaction that
 * appends the row explaining the change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->integer('point_balance')->default(0)->after('is_verified');
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null')
                ->comment('Who caused this row — the operator for a top-up, the shop owner for a spend');
            $table->foreignId('order_id')->nullable()->constrained()->onDelete('set null');
            $table->integer('points')->comment('Signed: positive credits, negative debits');
            $table->integer('balance_after')->comment('The resulting balance, so the ledger is auditable without replaying it');
            $table->enum('reason', ['top_up', 'spend', 'refund', 'adjustment', 'opening_balance']);
            $table->string('reference')->nullable()->comment('External payment reference for a top-up');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'created_at']);
            $table->index('reason');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('point_balance');
        });
    }
};
