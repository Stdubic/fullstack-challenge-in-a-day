<?php

use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    // Clear cache before each test to ensure isolation
    \Illuminate\Support\Facades\Cache::flush();
});

test('user can get market statistics', function () {
    // Create trades in the last 24 hours
    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
        'total_value' => 5000,
        'created_at' => now()->subHours(12),
    ]);

    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 51000,
        'amount' => 0.2,
        'total_value' => 10200,
        'created_at' => now()->subHours(6),
    ]);

    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 49000,
        'amount' => 0.15,
        'total_value' => 7350,
        'created_at' => now()->subHours(1),
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/stats?symbol=BTC&hours=24');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'symbol',
            'period_hours',
            'last_price',
            'high',
            'low',
            'volume',
            'volume_usd',
            'price_change',
            'price_change_percent',
            'trade_count',
        ]);

    expect($response->json('symbol'))->toBe('BTC');
    expect((float) $response->json('high'))->toBe(51000.0);
    expect((float) $response->json('low'))->toBe(49000.0);
    expect((float) $response->json('last_price'))->toBe(49000.0);
    expect($response->json('trade_count'))->toBe(3);
});

test('market statistics returns empty data when no trades exist', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/market/stats?symbol=BTC&hours=24');

    $response->assertStatus(200);
    expect($response->json('last_price'))->toBeNull();
    expect($response->json('high'))->toBeNull();
    expect($response->json('low'))->toBeNull();
    expect($response->json('volume'))->toBe(0);
    expect($response->json('trade_count'))->toBe(0);
});

test('market statistics calculates price change correctly', function () {
    // First trade (use 23 hours to ensure it's within the 24-hour window)
    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
        'created_at' => now()->subHours(23),
    ]);

    // Last trade
    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 55000,
        'amount' => 0.1,
        'created_at' => now()->subHours(1),
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/stats?symbol=BTC&hours=24');

    $response->assertStatus(200);
    expect((float) $response->json('price_change'))->toBe(5000.0);
    expect((float) $response->json('price_change_percent'))->toBe(10.0); // 10% increase
});

test('user can get market ticker', function () {
    // Clear cache and ensure clean state
    \Illuminate\Support\Facades\Cache::flush();

    // Delete ALL existing orders and trades for BTC to ensure clean state
    Order::where('symbol', 'BTC')->delete();
    Trade::where('symbol', 'BTC')->delete();

    // Create last trade without creating orders (use existing orders or create minimal trade)
    $buyer = User::factory()->create();
    $seller = User::factory()->create();

    $buyOrder = Order::create([
        'user_id' => $buyer->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_BUY,
        'price' => 50000,
        'amount' => 0.1,
        'locked_value' => 5000,
        'status' => Order::STATUS_FILLED,
    ]);

    $sellOrder = Order::create([
        'user_id' => $seller->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_SELL,
        'price' => 50000,
        'amount' => 0.1,
        'locked_value' => 0,
        'status' => Order::STATUS_FILLED,
    ]);

    Trade::create([
        'buy_order_id' => $buyOrder->id,
        'sell_order_id' => $sellOrder->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
        'total_value' => 5000,
        'commission' => 75,
        'created_at' => now()->subMinutes(5),
    ]);

    // Create buy orders with explicit amounts (Full Match Only requires equal amounts)
    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_BUY,
        'price' => 49000,
        'amount' => 0.1, // Explicit amount
        'locked_value' => 4900, // price * amount
        'status' => Order::STATUS_OPEN,
    ]);

    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_BUY,
        'price' => 49500,
        'amount' => 0.1, // Explicit amount
        'locked_value' => 4950, // price * amount
        'status' => Order::STATUS_OPEN,
    ]);

    // Create sell orders with explicit amounts (Full Match Only requires equal amounts)
    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_SELL,
        'price' => 51000,
        'amount' => 0.1, // Explicit amount
        'locked_value' => 0,
        'status' => Order::STATUS_OPEN,
    ]);

    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_SELL,
        'price' => 50500,
        'amount' => 0.1, // Explicit amount
        'locked_value' => 0,
        'status' => Order::STATUS_OPEN,
    ]);

    // Clear cache again after creating orders to ensure fresh data
    \Illuminate\Support\Facades\Cache::forget('market:ticker:BTC');

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/ticker?symbol=BTC');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'symbol',
            'last_price',
            'best_bid',
            'best_ask',
            'spread',
            'spread_percent',
            'updated_at',
        ]);

    expect($response->json('symbol'))->toBe('BTC');
    expect((float) $response->json('last_price'))->toBe(50000.0);
    expect((float) $response->json('best_bid'))->toBe(49500.0); // Highest buy order
    expect((float) $response->json('best_ask'))->toBe(50500.0); // Lowest sell order
    expect((float) $response->json('spread'))->toBe(1000.0); // 50500 - 49500
});

test('market ticker calculates spread percentage correctly', function () {
    // Clear cache and ensure clean state
    \Illuminate\Support\Facades\Cache::flush();

    // Delete ALL existing orders and trades for BTC to ensure clean state
    Order::where('symbol', 'BTC')->delete();
    Trade::where('symbol', 'BTC')->delete();

    // Create last trade without creating orders (use existing orders or create minimal trade)
    $buyer = User::factory()->create();
    $seller = User::factory()->create();

    $buyOrder = Order::create([
        'user_id' => $buyer->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_BUY,
        'price' => 50000,
        'amount' => 0.1,
        'locked_value' => 5000,
        'status' => Order::STATUS_FILLED,
    ]);

    $sellOrder = Order::create([
        'user_id' => $seller->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_SELL,
        'price' => 50000,
        'amount' => 0.1,
        'locked_value' => 0,
        'status' => Order::STATUS_FILLED,
    ]);

    Trade::create([
        'buy_order_id' => $buyOrder->id,
        'sell_order_id' => $sellOrder->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
        'total_value' => 5000,
        'commission' => 75,
    ]);

    // Mark all orders created by Trade factory as FILLED (not OPEN) so they don't interfere
    Order::query()->update(['status' => Order::STATUS_FILLED]);

    // Use Order::create() directly to avoid factory side effects
    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_BUY,
        'price' => 49000,
        'amount' => 0.1, // Explicit amount (Full Match Only)
        'locked_value' => 4900, // price * amount
        'status' => Order::STATUS_OPEN,
    ]);

    Order::create([
        'user_id' => $this->user->id,
        'symbol' => 'BTC',
        'side' => Order::SIDE_SELL,
        'price' => 50000,
        'amount' => 0.1, // Explicit amount (Full Match Only)
        'locked_value' => 0,
        'status' => Order::STATUS_OPEN,
    ]);

    // Clear cache again after creating orders to ensure fresh data
    \Illuminate\Support\Facades\Cache::forget('market:ticker:BTC');

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/ticker?symbol=BTC');

    $response->assertStatus(200);
    // Spread: 1000, Spread %: (1000 / 49000) * 100 = ~2.04%
    expect((float) $response->json('spread'))->toBe(1000.0);
    $spreadPercent = (float) $response->json('spread_percent');
    expect($spreadPercent)->toBeGreaterThan(2.0);
    expect($spreadPercent)->toBeLessThan(2.1);
});

test('market ticker returns null when no orders exist', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/market/ticker?symbol=BTC');

    $response->assertStatus(200);
    expect($response->json('best_bid'))->toBeNull();
    expect($response->json('best_ask'))->toBeNull();
    expect($response->json('spread'))->toBeNull();
});

test('user can get price history', function () {
    // Create trades at different times
    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
        'created_at' => now()->subHours(3),
    ]);

    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 51000,
        'amount' => 0.2,
        'created_at' => now()->subHours(2),
    ]);

    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 49000,
        'amount' => 0.15,
        'created_at' => now()->subHours(1),
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/price-history?symbol=BTC&interval=1h&limit=10');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'symbol',
            'interval',
            'data' => [
                '*' => ['time', 'open', 'high', 'low', 'close', 'volume'],
            ],
        ]);

    expect($response->json('symbol'))->toBe('BTC');
    expect($response->json('interval'))->toBe('1h');
    expect($response->json('data'))->toBeArray();
});

test('price history respects limit parameter', function () {
    for ($i = 0; $i < 20; $i++) {
        Trade::factory()->create([
            'symbol' => 'BTC',
            'price' => 50000 + ($i * 100),
            'created_at' => now()->subHours(20 - $i),
        ]);
    }

    $response = $this->actingAs($this->user)
        ->getJson('/api/market/price-history?symbol=BTC&interval=1h&limit=5');

    $response->assertStatus(200);
    expect(count($response->json('data')))->toBeLessThanOrEqual(5);
});

test('price history handles different intervals', function () {
    Trade::factory()->create([
        'symbol' => 'BTC',
        'price' => 50000,
        'created_at' => now()->subMinutes(30),
    ]);

    $intervals = ['1m', '5m', '15m', '1h', '4h', '24h'];

    foreach ($intervals as $interval) {
        $response = $this->actingAs($this->user)
            ->getJson("/api/market/price-history?symbol=BTC&interval={$interval}&limit=10");

        $response->assertStatus(200);
        expect($response->json('interval'))->toBe($interval);
    }
});
