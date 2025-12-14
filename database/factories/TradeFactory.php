<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Trade>
 */
class TradeFactory extends Factory
{
    protected $model = Trade::class;

    public function definition(): array
    {
        $price = fake()->randomFloat(2, 10000, 100000);
        $amount = fake()->randomFloat(8, 0.001, 10);
        $totalValue = $price * $amount;
        $commission = $totalValue * 0.015; // 1.5%

        return [
            'buy_order_id' => Order::factory(),
            'sell_order_id' => Order::factory(),
            'buyer_id' => User::factory(),
            'seller_id' => User::factory(),
            'symbol' => fake()->randomElement(['BTC', 'ETH']),
            'price' => $price,
            'amount' => $amount,
            'total_value' => $totalValue,
            'commission' => $commission,
        ];
    }

    public function btc(): static
    {
        return $this->state(fn (array $attributes) => [
            'symbol' => 'BTC',
        ]);
    }

    public function eth(): static
    {
        return $this->state(fn (array $attributes) => [
            'symbol' => 'ETH',
        ]);
    }
}
