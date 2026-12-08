<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hold a registration until its email address is proven.
     *
     * Registration used to write a `users` row and a 4 MB identity document on
     * the first POST, with nothing establishing that the address existed. A bot
     * could fill the database and the storage volume for free. Everything now
     * waits here — a few hundred bytes, no file — until a six-digit code sent
     * to that address comes back. `PendingRegistration` is prunable, so rows
     * that are never confirmed disappear on their own.
     *
     * The code is hashed for the same reason the delivery OTP is: a leaked
     * table should not hand over a working credential.
     */
    public function up(): void
    {
        Schema::create('pending_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->string('password')->comment('Already hashed; copied onto the user as-is');
            $table->string('phone');
            $table->string('timezone')->default('UTC');
            $table->enum('role', ['shop', 'delivery']);
            $table->enum('vehicle_type', ['bike', 'car', 'pickup'])->nullable();
            $table->string('code_hash');
            $table->timestamp('code_expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('terms_accepted_at');
            $table->timestamps();
        });

        // When the account is finally created, the consent recorded above is
        // copied here, so the agreement survives the pending row being deleted.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable()->after('verified');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_registrations');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('terms_accepted_at');
        });
    }
};
