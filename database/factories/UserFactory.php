<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'phone' => fake()->numerify('7#######'),
            // UTC by default so tests are deterministic. SetTimezoneMiddleware
            // mutates the process timezone per request, so a non-UTC default
            // would make time-based assertions depend on the server's offset.
            // Use inTimezone() when a test is specifically about timezones.
            'timezone' => 'UTC',
            'role' => 'shop',
            'verified' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * An administrator.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
            'verified' => true,
        ]);
    }

    /**
     * A shop owner.
     */
    public function shop(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'shop',
        ]);
    }

    /**
     * A delivery driver. Defaults to a bike, since that is the most
     * constrained vehicle type (10km range) and therefore the most
     * revealing one to test against.
     */
    public function delivery(string $vehicleType = 'bike'): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'delivery',
            'vehicle_type' => $vehicleType,
        ]);
    }

    /**
     * An account still awaiting admin approval of its ID document.
     */
    public function pendingApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'verified' => false,
        ]);
    }

    /**
     * A user in a specific timezone. Real users are in Asia/Beirut.
     */
    public function inTimezone(string $timezone): static
    {
        return $this->state(fn (array $attributes) => [
            'timezone' => $timezone,
        ]);
    }

    /**
     * A driver locked out of accepting orders after repeated cancellations.
     */
    /**
     * A driver whose monthly fee is due in `$days`. Negative days put them
     * past due without blocking them, which is the state the nightly
     * `drivers:enforce-subscriptions` command is supposed to find.
     */
    public function subscriptionDueIn(int $days): static
    {
        return $this->state(fn () => [
            'subscription_due_at' => now()->addDays($days),
            'subscription_disabled_at' => null,
        ]);
    }

    /** A driver already blocked for an unpaid fee. */
    public function subscriptionBlocked(): static
    {
        return $this->state(fn () => [
            'subscription_due_at' => now()->subDays(3),
            'subscription_disabled_at' => now()->subDay(),
        ]);
    }

    public function onCooldown(int $minutes = 30): static
    {
        return $this->state(fn (array $attributes) => [
            'cooldown_all_until' => now()->addMinutes($minutes),
            'cancellation_count' => 3,
        ]);
    }
}
