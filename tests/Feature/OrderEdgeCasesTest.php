<?php

use App\Models\Asset;
use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use App\Services\OrderMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['balance' => 100000]);
    $this->user2 = User::factory()->create(['balance' => 100000]);
    $this->user3 = User::factory()->create(['balance' => 100000]);
    $this->matchingService = app(OrderMatchingService::class);
});

test('order with exact price match executes correctly', function () {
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
        'price' => 50000, // Exact same price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $this->user->update(['balance' => 95000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->price)->toBe(50000.0);
});

test('order matches with earliest order when prices are equal', function () {
    // Create two sell orders at same price, different times
    $sellOrder1 = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
        'created_at' => now()->subMinute(),
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.1,
    ]);

    $sellOrder2 = Order::create([
        'user_id' => $this->user3->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
        'created_at' => now(),
    ]);

    Asset::create([
        'user_id' => $this->user3->id,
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

    $this->user->update(['balance' => 95000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect($trade->sell_order_id)->toBe($sellOrder1->id); // Should match earliest
});

test('order with very small amount executes correctly', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 0.00000001, // Very small amount
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 0.00000001,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.00000001,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0.0005, // 50000 * 0.00000001
    ]);

    $this->user->update(['balance' => 99999.9995]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->amount)->toBe(0.00000001);
});

test('order validation rejects negative price', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => -1000,
            'amount' => 0.1,
        ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('price');
});

test('order validation rejects negative amount', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => -0.1,
        ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('amount');
});

test('order validation rejects zero price', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 0,
            'amount' => 0.1,
        ]);

    $response->assertStatus(422);
});

test('order validation rejects zero amount', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0,
        ]);

    $response->assertStatus(422);
});

test('order validation rejects invalid symbol', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'INVALID',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.1,
        ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('symbol');
});

test('order validation rejects invalid side', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'invalid',
            'price' => 50000,
            'amount' => 0.1,
        ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('side');
});

test('order validation requires all fields', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', []);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKeys(['symbol', 'side', 'price', 'amount']);
});

test('user cannot cancel order that does not exist', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders/99999/cancel');

    $response->assertStatus(404);
});

test('user cannot cancel order that is already filled', function () {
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

test('user cannot cancel order that is already cancelled', function () {
    $order = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_CANCELLED,
        'locked_value' => 5000,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(404);
});

test('order matching handles very large amounts correctly', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000,
        'amount' => 10.0, // Large amount
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'amount' => 0,
        'locked_amount' => 10.0,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 10.0,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 500000, // 50000 * 10
    ]);

    $this->user->update(['balance' => 500000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->amount)->toBe(10.0);
    expect((float) $trade->total_value)->toBe(500000.0);
    expect((float) $trade->commission)->toBe(7500.0); // 500000 * 0.015
});

test('order matching handles high precision prices correctly', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 50000.12345678,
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
        'price' => 50000.12345679,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000.012345679,
    ]);

    $this->user->update(['balance' => 95000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect((float) $trade->price)->toBe(50000.12345678);
});

test('order matching with different symbol does not match', function () {
    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'ETH',
        'side' => 'sell',
        'price' => 3000,
        'amount' => 1.0,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'ETH',
        'amount' => 0,
        'locked_amount' => 1.0,
    ]);

    $buyOrder = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC', // Different symbol
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $this->user->update(['balance' => 95000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->toBeNull();
});

test('order matching prioritizes lower sell price when multiple matches exist', function () {
    $sellOrder1 = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000, // Lowest price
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

    $sellOrder2 = Order::create([
        'user_id' => $this->user3->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 49000, // Higher price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user3->id,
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

    $this->user->update(['balance' => 95000]);

    $trade = $this->matchingService->matchOrder($buyOrder);

    expect($trade)->not->toBeNull();
    expect($trade->sell_order_id)->toBe($sellOrder1->id); // Should match lowest price
    expect((float) $trade->price)->toBe(48000.0);
});

test('order matching prioritizes higher buy price when multiple matches exist', function () {
    $buyOrder1 = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000, // Highest price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 5000,
    ]);

    $this->user->update(['balance' => 95000]);

    $buyOrder2 = Order::create([
        'user_id' => $this->user3->id,
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 49000, // Lower price
        'amount' => 0.1,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 4900,
    ]);

    $this->user3->update(['balance' => 95100]);

    $sellOrder = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'BTC',
        'side' => 'sell',
        'price' => 48000,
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

    $trade = $this->matchingService->matchOrder($sellOrder);

    expect($trade)->not->toBeNull();
    expect($trade->buy_order_id)->toBe($buyOrder1->id); // Should match highest price
    expect((float) $trade->price)->toBe(48000.0);
});

test('balance remains correct after multiple trades', function () {
    // First trade
    $sellOrder1 = Order::create([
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

    $this->user->update(['balance' => 95000]);
    $this->matchingService->matchOrder($buyOrder1);

    // Second trade
    $sellOrder2 = Order::create([
        'user_id' => $this->user2->id,
        'symbol' => 'ETH',
        'side' => 'sell',
        'price' => 3000,
        'amount' => 1.0,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 0,
    ]);

    Asset::create([
        'user_id' => $this->user2->id,
        'symbol' => 'ETH',
        'amount' => 0,
        'locked_amount' => 1.0,
    ]);

    $buyOrder2 = Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'ETH',
        'side' => 'buy',
        'price' => 3000,
        'amount' => 1.0,
        'status' => Order::STATUS_OPEN,
        'locked_value' => 3000,
    ]);

    $this->user->refresh();
    $initialBalance = $this->user->balance;
    $this->user->update(['balance' => (float) $initialBalance - 3000]);

    $this->matchingService->matchOrder($buyOrder2);

    $this->user->refresh();
    $this->user2->refresh();

    // Verify balances are correct
    expect((float) $this->user->balance)->toBeGreaterThan(0);
    expect((float) $this->user2->balance)->toBeGreaterThan(100000); // Should have received funds
});

test('asset creation happens automatically on trade', function () {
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

    // Buyer has no BTC asset yet
    expect(Asset::where('user_id', $this->user->id)->where('symbol', 'BTC')->count())->toBe(0);

    $this->user->update(['balance' => 95000]);
    $this->matchingService->matchOrder($buyOrder);

    // Asset should be created automatically
    $buyerAsset = Asset::where('user_id', $this->user->id)->where('symbol', 'BTC')->first();
    expect($buyerAsset)->not->toBeNull();
    expect((float) $buyerAsset->amount)->toBe(0.1);
});

test('commission is always calculated correctly regardless of price', function () {
    $prices = [1000, 10000, 50000, 100000, 1000000];

    foreach ($prices as $price) {
        $sellOrder = Order::create([
            'user_id' => $this->user2->id,
            'symbol' => 'BTC',
            'side' => 'sell',
            'price' => $price,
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
            'price' => $price + 1000,
            'amount' => 0.1,
            'status' => Order::STATUS_OPEN,
            'locked_value' => ($price + 1000) * 0.1,
        ]);

        $this->user->update(['balance' => 100000]);
        $trade = $this->matchingService->matchOrder($buyOrder);

        $expectedCommission = 0.1 * $price * 0.015;
        expect((float) $trade->commission)->toBe($expectedCommission);

        // Clean up for next iteration
        Trade::truncate();
        Order::where('id', '>', 0)->delete();
        Asset::where('id', '>', 0)->delete();
        $this->user->update(['balance' => 100000]);
        $this->user2->update(['balance' => 100000]);
    }
});
