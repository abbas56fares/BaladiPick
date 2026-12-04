<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'delivery_id' => null,
            'client_name' => fake()->name(),
            'client_phone' => fake()->numerify('7#######'),
            'client_lat' => ShopFactory::BEIRUT_LAT + 0.02,
            'client_lng' => ShopFactory::BEIRUT_LNG + 0.02,
            'shop_lat' => ShopFactory::BEIRUT_LAT,
            'shop_lng' => ShopFactory::BEIRUT_LNG,
            'order_contents' => 'Small package - coffee and pastries',
            'order_price' => 15.00,
            'distance_km' => 2.50,
            'vehicle_type' => 'bike',
            'delivery_cost' => 3.00,
            'profit' => 1.50,
            'status' => 'available',
            'qr_code' => null,
            'qr_verified' => false,
            'delivery_otp' => null,
            'delivery_verified' => false,
        ];
    }

    public function vehicle(string $type): static
    {
        return $this->state(fn (array $attributes) => [
            'vehicle_type' => $type,
        ]);
    }

    /**
     * Accepted by a driver, awaiting the shop's QR confirmation.
     */
    public function acceptedBy(User $driver): static
    {
        return $this->state(fn (array $attributes) => [
            'delivery_id' => $driver->id,
            'status' => 'pending',
            'qr_code' => 'ORDER-TEST-'.fake()->unique()->numberBetween(1000, 9999),
        ]);
    }

    /**
     * Picked up and on the road: QR confirmed, a code issued to the client.
     *
     * The stored value is a hash, as it is in production — the plain code is
     * the argument, so a test can submit it without ever reading it back out
     * of the database.
     */
    public function inTransit(User $driver, string $otp = '123456'): static
    {
        return $this->state(fn (array $attributes) => [
            'delivery_id' => $driver->id,
            'status' => 'in_transit',
            'qr_code' => 'ORDER-TEST-'.fake()->unique()->numberBetween(1000, 9999),
            'qr_verified' => true,
            'qr_verified_at' => now(),
            'delivery_otp' => Hash::make($otp),
            'delivery_otp_expires_at' => now()->addHours(24),
        ]);
    }

    /** In transit with a code that has already passed its deadline. */
    public function withExpiredOtp(User $driver, string $otp = '123456'): static
    {
        return $this->inTransit($driver, $otp)->state(fn (array $attributes) => [
            'delivery_otp_expires_at' => now()->subMinute(),
        ]);
    }

    public function delivered(User $driver): static
    {
        return $this->state(fn (array $attributes) => [
            'delivery_id' => $driver->id,
            'status' => 'delivered',
            'qr_verified' => true,
            'qr_verified_at' => now(),
            'delivery_verified' => true,
            'delivery_verified_at' => now(),
        ]);
    }

    /**
     * Beyond the 10km bike limit, for range-filtering tests.
     */
    public function farAway(): static
    {
        return $this->state(fn (array $attributes) => [
            'distance_km' => 45.00,
        ]);
    }
}
