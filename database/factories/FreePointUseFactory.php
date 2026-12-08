<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\FreePointUse>
 */
class FreePointUseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            // `order_id` is unique, so each use needs its own order. Tests that
            // care which order it was pass one in.
            'order_id' => Order::factory(),
            'used_on' => now()->toDateString(),
            'refunded_at' => null,
        ];
    }

    public function returned(): static
    {
        return $this->state(fn () => ['refunded_at' => now()]);
    }
}
