<?php

use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['balance' => 10000]);
    $this->user2 = User::factory()->create(['balance' => 10000]);
});

test('user can get their trade history', function () {
    // Create a trade
    $buyOrder = Order::factory()->create([
        'user_id' => $this->user->id,
        'side' => Order::SIDE_BUY,
        'status' => Order::STATUS_FILLED,
    ]);

    $sellOrder = Order::factory()->create([
        'user_id' => $this->user2->id,
        'side' => Order::SIDE_SELL,
        'status' => Order::STATUS_FILLED,
    ]);

    $trade = Trade::factory()->create([
        'buy_order_id' => $buyOrder->id,
        'sell_order_id' => $sellOrder->id,
        'buyer_id' => $this->user->id,
        'seller_id' => $this->user2->id,
        'symbol' => 'BTC',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'trades' => [
                '*' => ['id', 'symbol', 'price', 'amount', 'side', 'created_at'],
            ],
            'pagination',
        ]);

    expect($response->json('trades'))->toHaveCount(1);
    expect($response->json('trades.0.side'))->toBe('buy');
});

test('user can filter trades by symbol', function () {
    Trade::factory()->create([
        'buyer_id' => $this->user->id,
        'seller_id' => $this->user2->id,
        'symbol' => 'BTC',
    ]);

    Trade::factory()->create([
        'buyer_id' => $this->user->id,
        'seller_id' => $this->user2->id,
        'symbol' => 'ETH',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades?symbol=BTC');

    $response->assertStatus(200);
    expect($response->json('trades'))->toHaveCount(1);
    expect($response->json('trades.0.symbol'))->toBe('BTC');
});

test('user can paginate trade history', function () {
    // Create multiple trades
    for ($i = 0; $i < 15; $i++) {
        Trade::factory()->create([
            'buyer_id' => $this->user->id,
            'seller_id' => $this->user2->id,
            'symbol' => 'BTC',
        ]);
    }

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades?limit=10&page=1');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'trades',
            'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);

    expect($response->json('trades'))->toHaveCount(10);
    expect($response->json('pagination.total'))->toBe(15);
    expect($response->json('pagination.current_page'))->toBe(1);
    expect($response->json('pagination.last_page'))->toBe(2);
});

test('user can get specific trade details', function () {
    $trade = Trade::factory()->create([
        'buyer_id' => $this->user->id,
        'seller_id' => $this->user2->id,
        'symbol' => 'BTC',
        'price' => 50000,
        'amount' => 0.1,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/trades/{$trade->id}");

    $response->assertStatus(200)
        ->assertJsonStructure([
            'trade' => [
                'id',
                'symbol',
                'price',
                'amount',
                'total_value',
                'commission',
                'side',
                'counterparty',
                'created_at',
            ],
        ]);

    expect($response->json('trade.id'))->toBe($trade->id);
    expect($response->json('trade.side'))->toBe('buy');
});

test('user cannot access other users trade', function () {
    $trade = Trade::factory()->create([
        'buyer_id' => $this->user2->id,
        'seller_id' => $this->user->id,
        'symbol' => 'BTC',
    ]);

    // user2 created this trade, but user1 tries to access it
    // Actually, user1 should be able to see it since they're the seller
    // Let's test with a third user
    $user3 = User::factory()->create();

    $response = $this->actingAs($user3)
        ->getJson("/api/trades/{$trade->id}");

    $response->assertStatus(404);
});

test('trade history shows both buy and sell trades', function () {
    // User as buyer
    Trade::factory()->create([
        'buyer_id' => $this->user->id,
        'seller_id' => $this->user2->id,
        'symbol' => 'BTC',
    ]);

    // User as seller
    Trade::factory()->create([
        'buyer_id' => $this->user2->id,
        'seller_id' => $this->user->id,
        'symbol' => 'ETH',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades');

    $response->assertStatus(200);
    expect($response->json('trades'))->toHaveCount(2);

    $sides = collect($response->json('trades'))->pluck('side')->toArray();
    expect($sides)->toContain('buy');
    expect($sides)->toContain('sell');
});

test('trade history returns empty array when user has no trades', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/trades');

    $response->assertStatus(200);
    expect($response->json('trades'))->toBeArray();
    expect($response->json('trades'))->toHaveCount(0);
});

test('trade history respects limit parameter', function () {
    for ($i = 0; $i < 25; $i++) {
        Trade::factory()->create([
            'buyer_id' => $this->user->id,
            'seller_id' => $this->user2->id,
        ]);
    }

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades?limit=5');

    $response->assertStatus(200);
    expect($response->json('trades'))->toHaveCount(5);
});

test('trade history max limit is 100', function () {
    for ($i = 0; $i < 150; $i++) {
        Trade::factory()->create([
            'buyer_id' => $this->user->id,
            'seller_id' => $this->user2->id,
        ]);
    }

    $response = $this->actingAs($this->user)
        ->getJson('/api/trades?limit=200');

    $response->assertStatus(200);
    expect($response->json('trades'))->toHaveCount(100);
    expect($response->json('pagination.per_page'))->toBe(100);
});
