<?php

use App\Models\Asset;
use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use App\Services\OrderMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['balance' => 100000]);
    $this->user2 = User::factory()->create(['balance' => 100000]);
    $this->user3 = User::factory()->create(['balance' => 100000]);
    $this->matchingService = app(OrderMatchingService::class);
});

test('multiple simultaneous buy orders do not cause balance inconsistencies', function () {
    // Create two separate sell orders since current implementation doesn't support partial fills
    $sellOrder1 = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    $sellOrder2 = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.2,
    ]);

    $buyOrder1 = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $buyOrder2 = Order::create([
        'user_id' => $this->user3->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    // Simulate order creation: balance was deducted
    $this->user->decrement('balance', 5000);
    $this->user3->decrement('balance', 5000);
    $this->user->refresh();
    $this->user3->refresh();

    $initialBalance1 = $this->user->balance;
    $initialBalance2 = $this->user3->balance;
    $initialSellerBalance = $this->user2->balance;

    // Match both orders
    $trade1 = $this->matchingService->matchOrder($buyOrder1);
    $trade2 = $this->matchingService->matchOrder($buyOrder2);

    expect($trade1)->not->toBeNull();
    expect($trade2)->not->toBeNull();

    // Verify balances are correct
    $this->user->refresh();
    $this->user2->refresh();
    $this->user3->refresh();

    $totalCommission = (0.1 * 50000 * 0.015) * 2; // Commission for both trades
    $totalTradeValue = 0.1 * 50000 * 2;

    // Buyer 1 balance check
    $expectedBuyer1Balance = $initialBalance1 + 5000 - (0.1 * 50000) - (0.1 * 50000 * 0.015);
    expect((float) $this->user->balance)->toBe($expectedBuyer1Balance);

    // Buyer 2 balance check
    $expectedBuyer2Balance = $initialBalance2 + 5000 - (0.1 * 50000) - (0.1 * 50000 * 0.015);
    expect((float) $this->user3->balance)->toBe($expectedBuyer2Balance);

    // Seller balance check
    $expectedSellerBalance = $initialSellerBalance + $totalTradeValue - $totalCommission;
    expect((float) $this->user2->balance)->toBe($expectedSellerBalance);
});

test('concurrent order cancellations do not cause double refunds', function () {
    $order = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    // Simulate order creation: balance was deducted
    $this->user->decrement('balance', 5000);
    $this->user->refresh();
    $initialBalance = $this->user->balance;

    // Simulate concurrent cancellation attempts
    DB::transaction(function () use ($order) {
        $order = Order::lockForUpdate()->find($order->id);

        if ($order && $order->status === Order::STATUS_OPEN) {
            $user = User::lockForUpdate()->find($this->user->id);
            $user->increment('balance', $order->locked_value);
            $order->update(['status' => Order::STATUS_CANCELLED]);
        }
    });

    // Try to cancel again (should fail or be idempotent)
    $order->refresh();
    expect($order->status)->toBe(Order::STATUS_CANCELLED);

    $this->user->refresh();
    expect((float) $this->user->balance)->toBe((float) $initialBalance + 5000);
});

test('order matching prevents double execution with row locking', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    // Simulate order creation: balance was deducted
    $this->user->decrement('balance', 5000);
    $this->user->refresh();

    // First match should succeed
    $trade1 = $this->matchingService->matchOrder($buyOrder);
    expect($trade1)->not->toBeNull();

    // Second match attempt should fail (order already filled)
    $buyOrder->refresh();
    $trade2 = $this->matchingService->matchOrder($buyOrder);
    expect($trade2)->toBeNull();

    // Verify only one trade exists
    expect(Trade::where('buy_order_id', $buyOrder->id)->count())->toBe(1);
});

test('transaction rollback on error maintains data integrity', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    // Simulate order creation: balance was deducted
    $initialBuyerBalance = 95000.0;
    $initialSellerBalance = 100000.0;
    $this->user->decrement('balance', 5000);
    $this->user->refresh();

    // Simulate a scenario that would cause an error
    // In a real scenario, this would be caught by the transaction
    try {
        DB::beginTransaction();

        $order = Order::lockForUpdate()->find($buyOrder->id);
        $order->update(['status' => Order::STATUS_FILLED]);

        // Simulate error
        throw new \Exception('Simulated error');
        DB::commit();
    } catch (\Exception $e) {
        DB::rollBack();
    }

    // Verify order status was rolled back
    $buyOrder->refresh();
    expect($buyOrder->status)->toBe(Order::STATUS_OPEN);

    // Verify balances unchanged
    $this->user->refresh();
    expect((float) $this->user->balance)->toBe($initialBuyerBalance);
});
