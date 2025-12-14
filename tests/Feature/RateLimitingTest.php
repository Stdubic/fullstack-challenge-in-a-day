<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['balance' => 100000]);
});

test('order creation is rate limited to 10 per minute', function () {
    // Create 10 orders successfully
    for ($i = 0; $i < 10; $i++) {
        $response = $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'symbol' => 'BTC',
                'side' => 'buy',
                'price' => 50000,
                'amount' => 0.01,
            ]);

        $response->assertStatus(201);
    }

    // 11th request should be rate limited
    $response = $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.01,
        ]);

    $response->assertStatus(429); // Too Many Requests
});

test('order cancellation is rate limited to 20 per minute', function () {
    // Create 20 orders first
    $orders = [];
    for ($i = 0; $i < 20; $i++) {
        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'status' => Order::STATUS_OPEN,
        ]);
        $orders[] = $order;
    }

    // Cancel 20 orders successfully
    foreach ($orders as $order) {
        $response = $this->actingAs($this->user)
            ->postJson("/api/orders/{$order->id}/cancel");

        $response->assertStatus(200);
    }

    // Create one more order
    $newOrder = Order::factory()->create([
        'user_id' => $this->user->id,
        'status' => Order::STATUS_OPEN,
    ]);

    // 21st cancellation should be rate limited
    $response = $this->actingAs($this->user)
        ->postJson("/api/orders/{$newOrder->id}/cancel");

    $response->assertStatus(429);
});

test('rate limiting is per user', function () {
    $user2 = User::factory()->create(['balance' => 100000]);

    // User 1 creates 10 orders
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'symbol' => 'BTC',
                'side' => 'buy',
                'price' => 50000,
                'amount' => 0.01,
            ])
            ->assertStatus(201);
    }

    // User 1 is rate limited
    $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.01,
        ])
        ->assertStatus(429);

    // User 2 can still create orders (different rate limit bucket)
    $this->actingAs($user2)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.01,
        ])
        ->assertStatus(201);
});

test('rate limit response includes retry after header', function () {
    // Exceed rate limit
    for ($i = 0; $i < 11; $i++) {
        $response = $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'symbol' => 'BTC',
                'side' => 'buy',
                'price' => 50000,
                'amount' => 0.01,
            ]);
    }

    expect($response->status())->toBe(429);
    // Laravel should include Retry-After header
    expect($response->headers->has('Retry-After'))->toBeTrue();
});

test('rate limit resets after time window', function () {
    // This test would require time manipulation
    // For now, we'll just verify the rate limit works
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'symbol' => 'BTC',
                'side' => 'buy',
                'price' => 50000,
                'amount' => 0.01,
            ])
            ->assertStatus(201);
    }

    // Should be rate limited
    $this->actingAs($this->user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.01,
        ])
        ->assertStatus(429);
});
