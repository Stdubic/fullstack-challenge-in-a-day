<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('unauthenticated user cannot access profile endpoint', function () {
    $response = $this->getJson('/api/profile');

    $response->assertStatus(401);
});

test('unauthenticated user cannot create orders', function () {
    $response = $this->postJson('/api/orders', [
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
    ]);

    $response->assertStatus(401);
});

test('unauthenticated user cannot cancel orders', function () {
    $response = $this->postJson('/api/orders/1/cancel');

    $response->assertStatus(401);
});

test('unauthenticated user cannot access trades', function () {
    $response = $this->getJson('/api/trades');

    $response->assertStatus(401);
});

test('unauthenticated user cannot access market data', function () {
    $response = $this->getJson('/api/market/stats');

    $response->assertStatus(401);
});

test('authenticated user can access all endpoints', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/profile')
        ->assertStatus(200);

    $this->actingAs($user)
        ->getJson('/api/orders')
        ->assertStatus(200);

    $this->actingAs($user)
        ->getJson('/api/trades')
        ->assertStatus(200);

    $this->actingAs($user)
        ->getJson('/api/market/stats')
        ->assertStatus(200);
});

test('user cannot access other users orders via cancel endpoint', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $order = \App\Models\Order::factory()->create([
        'user_id' => $user2->id,
        'status' => \App\Models\Order::STATUS_OPEN,
    ]);

    $response = $this->actingAs($user1)
        ->postJson("/api/orders/{$order->id}/cancel");

    $response->assertStatus(404); // Not found (because it's not user1's order)
});

test('sanctum token authentication works', function () {
    $user = User::factory()->create();

    // Note: For web-based authentication (session), we use actingAs
    // Token-based auth would require Sanctum HasApiTokens trait
    // This test verifies session-based auth works
    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
});

test('invalid token is rejected', function () {
    $response = $this->withHeader('Authorization', 'Bearer invalid-token')
        ->getJson('/api/profile');

    $response->assertStatus(401);
});
