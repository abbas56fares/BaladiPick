<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Shop>
 */
class ShopFactory extends Factory
{
    /**
     * Beirut city centre, used as the default pin so that distances in tests
     * are realistic for the market this app serves.
     */
    public const BEIRUT_LAT = 33.8938;

    public const BEIRUT_LNG = 35.5018;

    /**
     * Shops start with points.
     *
     * `point_balance` is not fillable — only PointsService may move it — so it
     * is set directly here rather than through the definition. Without it every
     * order-creation test would fail on an empty balance, which is correct
     * behaviour but not what those tests are about.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Shop $shop) {
            if ($shop->point_balance === null) {
                $shop->point_balance = 500;
            }
        });
    }

    /** A shop that cannot afford another delivery. */
    public function withoutPoints(): static
    {
        return $this->afterMaking(fn (Shop $shop) => $shop->point_balance = 0);
    }

    /** A shop with an exact balance, for the blocked-at-zero boundary. */
    public function withPoints(int $points): static
    {
        return $this->afterMaking(fn (Shop $shop) => $shop->point_balance = $points);
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->shop(),
            'shop_name' => fake()->company(),
            'phone' => fake()->numerify('7#######'),
            'address' => fake()->streetAddress(),
            'latitude' => self::BEIRUT_LAT,
            'longitude' => self::BEIRUT_LNG,
            'is_verified' => true,
        ];
    }

    /**
     * A shop the admin has not yet approved.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_verified' => false,
        ]);
    }

    /**
     * A shop with no map pin. Drivers cannot see these on the map, so this
     * state exists to prove the app degrades gracefully rather than crashing.
     */
    public function withoutPin(): static
    {
        return $this->state(fn (array $attributes) => [
            'latitude' => null,
            'longitude' => null,
        ]);
    }
}
