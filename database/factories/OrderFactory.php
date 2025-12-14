<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'symbol' => fake()->randomElement(['BTC', 'ETH']),
            'side' => fake()->randomElement([Order::SIDE_BUY, Order::SIDE_SELL]),
            'price' => fake()->randomFloat(2, 10000, 100000),
            'amount' => fake()->randomFloat(8, 0.001, 10),
            'locked_value' => fn (array $attributes) => $attributes['side'] === Order::SIDE_BUY
                ? $attributes['price'] * $attributes['amount']
                : 0,
            'status' => Order::STATUS_OPEN,
        ];
    }

    public function buy(): static
    {
        return $this->state(fn (array $attributes) => [
            'side' => Order::SIDE_BUY,
            'locked_value' => $attributes['price'] * $attributes['amount'],
        ]);
    }

    public function sell(): static
    {
        return $this->state(fn (array $attributes) => [
            'side' => Order::SIDE_SELL,
            'locked_value' => 0,
        ]);
    }

    public function filled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Order::STATUS_FILLED,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Order::STATUS_CANCELLED,
        ]);
    }
}
