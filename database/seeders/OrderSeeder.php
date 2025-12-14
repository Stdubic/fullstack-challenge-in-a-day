<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get users
        $trader1 = User::where('email', 'trader1@example.com')->first();
        $trader2 = User::where('email', 'trader2@example.com')->first();

        if (! $trader1 || ! $trader2) {
            $this->command->warn('Users not found. Please run UserSeeder first.');

            return;
        }

        // Create some sample open orders for the orderbook
        $orders = [
            // Buy orders (wanting to buy)
            [
                'user_id' => $trader1->id,
                'symbol' => 'BTC',
                'side' => Order::SIDE_BUY,
                'price' => 45000.00,
                'amount' => 0.1,
                'locked_value' => 4500.00,
                'status' => Order::STATUS_OPEN,
            ],
            [
                'user_id' => $trader1->id,
                'symbol' => 'BTC',
                'side' => Order::SIDE_BUY,
                'price' => 46000.00,
                'amount' => 0.05,
                'locked_value' => 2300.00,
                'status' => Order::STATUS_OPEN,
            ],
            [
                'user_id' => $trader2->id,
                'symbol' => 'ETH',
                'side' => Order::SIDE_BUY,
                'price' => 3000.00,
                'amount' => 1.0,
                'locked_value' => 3000.00,
                'status' => Order::STATUS_OPEN,
            ],
            // Sell orders (wanting to sell)
            [
                'user_id' => $trader2->id,
                'symbol' => 'BTC',
                'side' => Order::SIDE_SELL,
                'price' => 50000.00,
                'amount' => 0.2,
                'locked_value' => 0,
                'status' => Order::STATUS_OPEN,
            ],
            [
                'user_id' => $trader1->id,
                'symbol' => 'BTC',
                'side' => Order::SIDE_SELL,
                'price' => 51000.00,
                'amount' => 0.15,
                'locked_value' => 0,
                'status' => Order::STATUS_OPEN,
            ],
            [
                'user_id' => $trader2->id,
                'symbol' => 'ETH',
                'side' => Order::SIDE_SELL,
                'price' => 3200.00,
                'amount' => 2.0,
                'locked_value' => 0,
                'status' => Order::STATUS_OPEN,
            ],
        ];

        foreach ($orders as $orderData) {
            Order::create($orderData);
        }

        $this->command->info('Sample orders seeded successfully!');
        $this->command->info('Created buy and sell orders for BTC and ETH');
    }
}
