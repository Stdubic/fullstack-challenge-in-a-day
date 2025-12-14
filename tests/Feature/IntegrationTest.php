<?php

use App\Models\Asset;
use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('complete trading flow: login, place order, match, view trade', function () {
    // Setup: Create two users
    $buyer = User::factory()->create([
        'balance' => 10000,
        'email' => 'buyer@test.com',
    ]);

    $seller = User::factory()->create([
        'balance' => 5000,
        'email' => 'seller@test.com',
    ]);

    // Seller has BTC to sell
    Asset::factory()->create([
        'user_id' => $seller->id,
        'symbol' => 'BTC',
        'amount' => 0.5,
        'locked_amount' => 0,
    ]);

    // Step 1: Seller places a sell order
    $sellResponse = $this->actingAs($seller)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'sell',
            'price' => 50000,
            'amount' => 0.1,
        ]);

    $sellResponse->assertStatus(201);
    $sellOrderId = $sellResponse->json('order.id');

    // Verify seller's asset is locked
    $seller->refresh();
    $sellerAsset = $seller->getAsset('BTC');
    expect((float) $sellerAsset->amount)->toBe(0.4); // 0.5 - 0.1
    expect((float) $sellerAsset->locked_amount)->toBe(0.1);

    // Step 2: Buyer places a buy order that matches
    $buyResponse = $this->actingAs($buyer)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 51000, // Higher than seller's price, should match
            'amount' => 0.1,
        ]);

    $buyResponse->assertStatus(201);
    $buyOrderId = $buyResponse->json('order.id');

    // Step 3: Verify trade was created
    $trade = Trade::where('buy_order_id', $buyOrderId)
        ->where('sell_order_id', $sellOrderId)
        ->first();

    expect($trade)->not->toBeNull();
    expect((float) $trade->price)->toBe(50000.0); // Matches at seller's price
    expect((float) $trade->amount)->toBe(0.1);

    // Step 4: Verify orders are filled
    $buyOrder = Order::find($buyOrderId);
    $sellOrder = Order::find($sellOrderId);
    expect($buyOrder->status)->toBe(Order::STATUS_FILLED);
    expect($sellOrder->status)->toBe(Order::STATUS_FILLED);

    // Step 5: Verify balances and assets
    $buyer->refresh();
    $seller->refresh();

    // Buyer: Paid 5000 + commission (75) = 5075, started with 10000
    expect((float) $buyer->balance)->toBe(4925.0);

    // Seller: Received 5000 - commission (75) = 4925
    expect((float) $seller->balance)->toBe(9925.0);

    // Buyer now has BTC
    $buyerAsset = $buyer->getAsset('BTC');
    expect($buyerAsset)->not->toBeNull();
    expect((float) $buyerAsset->amount)->toBe(0.1);

    // Seller's asset is reduced
    $sellerAsset = $seller->getAsset('BTC');
    expect((float) $sellerAsset->amount)->toBe(0.4);
    expect((float) $sellerAsset->locked_amount)->toBe(0.0);

    // Step 6: Buyer can view their trade history
    $tradesResponse = $this->actingAs($buyer)
        ->getJson('/api/trades');

    $tradesResponse->assertStatus(200);
    expect($tradesResponse->json('trades'))->toHaveCount(1);
    expect($tradesResponse->json('trades.0.side'))->toBe('buy');

    // Step 7: Seller can view their trade history
    $sellerTradesResponse = $this->actingAs($seller)
        ->getJson('/api/trades');

    $sellerTradesResponse->assertStatus(200);
    expect($sellerTradesResponse->json('trades'))->toHaveCount(1);
    expect($sellerTradesResponse->json('trades.0.side'))->toBe('sell');
});

test('multiple users can trade simultaneously', function () {
    $users = User::factory()->count(5)->create(['balance' => 10000]);

    // Give some users assets
    foreach ($users->take(3) as $user) {
        Asset::factory()->create([
            'user_id' => $user->id,
            'symbol' => 'BTC',
            'amount' => 1.0,
        ]);
    }

    // Create multiple orders simultaneously
    $orders = [];
    foreach ($users as $index => $user) {
        if ($index < 3) {
            // First 3 users place sell orders
            $response = $this->actingAs($user)
                ->postJson('/api/orders', [
                    'symbol' => 'BTC',
                    'side' => 'sell',
                    'price' => 50000 + ($index * 1000),
                    'amount' => 0.1,
                ]);
        } else {
            // Last 2 users place buy orders
            $response = $this->actingAs($user)
                ->postJson('/api/orders', [
                    'symbol' => 'BTC',
                    'side' => 'buy',
                    'price' => 55000,
                    'amount' => 0.1,
                ]);
        }

        $response->assertStatus(201);
        $orders[] = $response->json('order.id');
    }

    // Verify trades were created (buy orders should match with sell orders)
    $trades = Trade::whereIn('buy_order_id', array_slice($orders, 3))
        ->orWhereIn('sell_order_id', array_slice($orders, 0, 3))
        ->get();

    expect($trades->count())->toBeGreaterThan(0);
});

test('order cancellation flow works correctly', function () {
    $user = User::factory()->create(['balance' => 10000]);

    // Create a buy order
    $orderResponse = $this->actingAs($user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.1,
        ]);

    $orderId = $orderResponse->json('order.id');

    // Verify balance is locked
    $user->refresh();
    expect((float) $user->balance)->toBe(5000.0);

    // Cancel the order
    $cancelResponse = $this->actingAs($user)
        ->postJson("/api/orders/{$orderId}/cancel");

    $cancelResponse->assertStatus(200);

    // Verify balance is released
    $user->refresh();
    expect((float) $user->balance)->toBe(10000.0);

    // Verify order is cancelled
    $order = Order::find($orderId);
    expect($order->status)->toBe(Order::STATUS_CANCELLED);
});

test('user can view their profile after trading', function () {
    $user = User::factory()->create(['balance' => 10000]);

    // Create an asset
    Asset::factory()->create([
        'user_id' => $user->id,
        'symbol' => 'BTC',
        'amount' => 0.5,
    ]);

    // View profile
    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'balance',
            'assets' => [
                '*' => ['symbol', 'amount', 'locked_amount', 'available'],
            ],
        ]);

    expect((float) $response->json('balance'))->toBe(10000.0);
    expect($response->json('assets'))->toHaveCount(1);
    expect($response->json('assets.0.symbol'))->toBe('BTC');
});
