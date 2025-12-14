<?php

use App\Models\Asset;
use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use App\Services\OrderMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['balance' => 10000]);
    $this->user2 = User::factory()->create(['balance' => 10000]);
    $this->matchingService = app(OrderMatchingService::class);
});

test('user can create a buy order', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.1,
        ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'message',
            'order' => ['id', 'symbol', 'side', 'price', 'amount', 'status'],
        ]);

    $this->assertDatabaseHas('orders', [
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
    ]);

    // Check that USD was locked
    $this->user->refresh();
    expect((float) $this->user->balance)->toBe(5000.0); // 10000 - (50000 * 0.1)
});

test('user cannot create buy order with insufficient balance', function () {
    $this->user->balance = 1000;
    $this->user->save();
    $this->user->refresh();

    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.1, // Requires 5000 USD
        ]);

    $response->assertStatus(400)
        ->assertJson(['error' => 'Insufficient balance']);
});

test('user can create a sell order', function () {
    // Create asset for user
    Asset::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'amount' => 1.0,
        'locked_amount' => 0,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'sell',
            'price' => 50000,
            'amount' => 0.5,
        ]);

    $response->assertStatus(201);

    // Check that asset was locked
    $asset = Asset::where('user_id', $this->user->id)->where('symbol', 'BTC')->first();
    expect((float) $asset->amount)->toBe(0.5); // 1.0 - 0.5
    expect((float) $asset->locked_amount)->toBe(0.5);
});

test('user cannot create sell order with insufficient asset', function () {
    Asset::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'amount' => 0.1,
        'locked_amount' => 0,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'sell',
            'price' => 50000,
            'amount' => 0.5, // More than available
        ]);

    $response->assertStatus(400)
        ->assertJson(['error' => 'Insufficient asset amount']);
});

test('buy order matches with sell order at seller price', function () {
    // Create sell order first
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000, // Lower price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    // Create asset for seller
    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    // Create buy order that should match
    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000, // Higher price, should match
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000, // 50000 * 0.1
    ]);

    // Simulate order creation: balance was deducted when order was created
    // User started with 10000, after order creation: 10000 - 5000 = 5000
    $this->user->decrement('balance', 5000);

    Event::fake();

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->price)->toBe(48000.0); // Matches at seller's price
    expect((float) $trade->amount)->toBe(0.1);

    // Check orders are filled
    $buyOrder->refresh();
    $sellOrder->refresh();
    expect($buyOrder->status)->toBe(Order::STATUS_FILLED);
    expect($sellOrder->status)->toBe(Order::STATUS_FILLED);

    // Check commission
    $expectedCommission = 0.1 * 48000 * 0.015; // 72 USD
    expect((float) $trade->commission)->toBe($expectedCommission);

    // Check buyer balance calculation:
    // Start: 5000 (after order creation, locked_value was deducted)
    // Release locked: 5000 + 5000 = 10000
    // Deduct actual cost: 10000 - 4800 (trade value) - 72 (commission) = 5128
    $this->user->refresh();
    $expectedBalance = 5000 + 5000 - (0.1 * 48000) - $expectedCommission; // 5000 + 5000 - 4800 - 72 = 5128
    expect((float) $this->user->balance)->toBe($expectedBalance);

    // Check seller received USD minus commission
    $this->user2->refresh();
    $expectedSellerBalance = 10000 + (0.1 * 48000) - $expectedCommission; // 10000 + 4800 - 72 = 14728
    expect((float) $this->user2->balance)->toBe($expectedSellerBalance);

    // Check buyer received asset
    $buyerAsset = Asset::where('user_id', $this->user->id)->where('symbol', 'BTC')->first();
    expect($buyerAsset)->not->toBeNull();
    expect((float) $buyerAsset->amount)->toBe(0.1);

    // Check seller asset is released
    $sellerAsset = Asset::where('user_id', $this->user2->id)->where('symbol', 'BTC')->first();
    expect((float) $sellerAsset->locked_amount)->toBe(0.0);

    Event::assertDispatched(\App\Events\OrderMatched::class);
});

test('sell order matches with buy order at seller price', function () {
    // Create buy order first
    $buyOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000, // Higher price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $this->user2->update(['balance' => 5000]);

    // Create sell order that should match
    $sellOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000, // Lower price, should match
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    Event::fake();

    $trade = $this->matchingService->matchOrder($sellOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->price)->toBe(48000.0); // Matches at seller's price
});

test('order does not match if prices do not align', function () {
    // Create sell order at higher price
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

    // Create buy order at lower price (should not match)
    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 48000, // Lower than sell price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 4800,
    ]);

    $this->user->update(['balance' => 5200]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->toBeNull();

    // Orders should still be open
    $buyOrder->refresh();
    $sellOrder->refresh();
    expect($buyOrder->status)->toBe(Order::STATUS_OPEN);
    expect($sellOrder->status)->toBe(Order::STATUS_OPEN);
});

test('user can cancel buy order and get locked USD back', function () {
    $order = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    // Simulate order creation: balance was deducted when order was created
    // User started with 10000, after order creation: 10000 - 5000 = 5000
    $this->user->decrement('balance', 5000);
    $this->user->refresh();

    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(200)
        ->assertJson(['message' => 'Order cancelled successfully']);

    $order->refresh();
    expect($order->status)->toBe(Order::STATUS_CANCELLED);

    $this->user->refresh();
    expect((float) $this->user->balance)->toBe(10000.0); // 5000 + 5000 (returned)
});

test('user can cancel sell order and get locked asset back', function () {
    Asset::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'amount' => 0.5,
        'locked_amount' => 0.5,
    ]);

    $order = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.5,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(200);

    $order->refresh();
    expect($order->status)->toBe(Order::STATUS_CANCELLED);

    $asset = Asset::where('user_id', $this->user->id)->where('symbol', 'BTC')->first();
    expect((float) $asset->amount)->toBe(1.0); // 0.5 + 0.5
    expect((float) $asset->locked_amount)->toBe(0.0);
});

test('user cannot cancel order that does not belong to them', function () {
    $order = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(404);
});

test('user cannot cancel already filled order', function () {
    $order = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_FILLED,
        'locked_value' => 5000,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(404);
});

test('order matching handles commission correctly', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 95000,
        'amount' => 0.01,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.01,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 100000,
        'amount' => 0.01,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 1000, // 100000 * 0.01
    ]);

    // Simulate order creation: balance was reduced by locked_value
    // User started with 10000, after order creation: 10000 - 1000 = 9000
    $this->user->decrement('balance', 1000);
    $this->user->refresh();

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();

    // Commission = 0.01 * 95000 * 0.015 = 14.25
    $expectedCommission = 0.01 * 95000 * 0.015;
    expect((float) $trade->commission)->toBe($expectedCommission);

    // Buyer balance calculation:
    // Start: 9000 (after order creation, locked_value was deducted)
    // Release locked: 9000 + 1000 = 10000
    // Deduct actual cost: 10000 - 950 (trade value) - 14.25 (commission) = 9035.75
    $this->user->refresh();
    expect((float) $this->user->balance)->toBe(9035.75);

    // Seller balance: 10000 + 950 - 14.25 = 10935.75
    $this->user2->refresh();
    expect((float) $this->user2->balance)->toBe(10935.75);
});

test('order matching is atomic and prevents race conditions', function () {
    // Create multiple buy orders that could match the same sell order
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

    $buyOrder1 = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $this->user->update(['balance' => 5000]);

    // Match first order
    $trade1 = $this->matchingService->matchOrder($buyOrder1);
    expect($trade1)->not->toBeNull();

    // Try to match again (should fail as order is already filled)
    $buyOrder1->refresh();
    $trade2 = $this->matchingService->matchOrder($buyOrder1);
    expect($trade2)->toBeNull();

    // Only one trade should exist
    expect(Trade::count())->toBe(1);
});

test('orderbook returns open orders for symbol', function () {
    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 51000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'ETH',
        'side' => 'buy',
        'price' => 3000,
        'amount' => 1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 3000,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/orders?symbol=BTC');

    $response->assertStatus(200);
    $orders = $response->json();

    expect(count($orders))->toBe(2);
    expect($orders[0]['symbol'])->toBe('BTC');
    expect($orders[1]['symbol'])->toBe('BTC');
});

test('user can get their own orders', function () {
    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 51000,
        'amount' => 0.1,
        'status' => Order::STATUS_FILLED,
        'locked_value' => 0,
    ]);

    Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 52000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5200,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/orders?my_orders=1');

    $response->assertStatus(200);
    $orders = $response->json();

    expect(count($orders))->toBe(2);
    expect($orders[0]['user_id'])->toBe($this->user->id);
    expect($orders[1]['user_id'])->toBe($this->user->id);
});
