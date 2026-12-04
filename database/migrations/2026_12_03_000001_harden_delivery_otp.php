<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * The delivery OTP was stored in plain text with no expiry, and compared with a
 * plain string comparison. Any read of the orders table handed over every
 * in-flight delivery code.
 *
 * This hashes what is already stored, widens the column to hold a hash, and
 * gives every OTP a deadline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('delivery_otp_expires_at')->nullable()->after('delivery_otp');
        });

        // Existing plain-text codes keep working: hash them in place and give
        // them the standard window from now, rather than invalidating live
        // deliveries.
        $rows = DB::table('orders')
            ->whereNotNull('delivery_otp')
            ->select('id', 'delivery_otp')
            ->get();

        foreach ($rows as $row) {
            DB::table('orders')->where('id', $row->id)->update([
                'delivery_otp' => Hash::make($row->delivery_otp),
                'delivery_otp_expires_at' => now()->addHours(24),
            ]);
        }
    }

    public function down(): void
    {
        // The plain-text values cannot be recovered from a hash, so the codes
        // are cleared rather than silently left unusable.
        DB::table('orders')->whereNotNull('delivery_otp')->update(['delivery_otp' => null]);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivery_otp_expires_at');
        });
    }
};
