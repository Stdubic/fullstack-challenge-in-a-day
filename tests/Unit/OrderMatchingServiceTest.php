<?php

use App\Models\Asset;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('buy order matches with lowest priced sell order', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $user3 = User::factory()->create(['balance' => 5000]);

    // Create multiple sell orders
    $sellOrder1 = Order::create([
        'user_id' => $user1->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000, // Lowest price, should match first
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $user1->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $sellOrder2 = Order::create([
        'user_id' => $user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 49000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $buyOrder = Order::create([
        'user_id' => $user3->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $service = app(OrderMatchingService::class);
    $trade = $service->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect($trade->sell_order_id)->toBe($sellOrder1->id); // Should match lowest price
});

test('sell order matches with highest priced buy order', function () {
    $user1 = User::factory()->create(['balance' => 5000]);
    $user2 = User::factory()->create(['balance' => 4900]);
    $user3 = User::factory()->create();

    // Create multiple buy orders
    $buyOrder1 = Order::create([
        'user_id' => $user1->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000, // Highest price, should match first
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $buyOrder2 = Order::create([
        'user_id' => $user2->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 49000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 4900,
    ]);

    $sellOrder = Order::create([
        'user_id' => $user3->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $user3->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $service = app(OrderMatchingService::class);
    $trade = $service->matchOrder($sellOrder);

    expect($trade)->not->toBeNull();
    expect($trade->buy_order_id)->toBe($buyOrder1->id); // Should match highest price
});

test('matchOrder returns null when no matching order exists', function () {
    $user = User::factory()->create(['balance' => 4800]);

    $buyOrder = Order::create([
        'user_id' => $user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 48000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 4800,
    ]);

    // No sell orders exist

    $service = app(OrderMatchingService::class);
    $trade = $service->matchOrder($buyOrder);

    expect($trade)->toBeNull();
});

test('commission rate is 1.5 percent', function () {
    $user1 = User::factory()->create(['balance' => 5000]);
    $user2 = User::factory()->create();

    $sellOrder = Order::create([
        'user_id' => $user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $buyOrder = Order::create([
        'user_id' => $user1->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $service = app(OrderMatchingService::class);
    $trade = $service->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    // Commission = 0.1 * 50000 * 0.015 = 75
    expect((float) $trade->commission)->toBe(75.0);
});
