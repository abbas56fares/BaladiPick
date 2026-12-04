<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `DeliveryController::updateSettings` validated and wrote `license_number`,
 * `latitude` and `longitude`. None of them were columns, so every save silently
 * discarded them and reported success. The User docblock already promised them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('license_number')->nullable()->after('vehicle_type');
            $table->decimal('latitude', 10, 8)->nullable()->after('license_number');
            $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['license_number', 'latitude', 'longitude']);
        });
    }
};
