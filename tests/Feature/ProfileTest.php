<?php

use App\Models\Asset;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

test('user can get their profile with balance and assets', function () {
    $user = User::factory()->create(['balance' => 5000.50]);

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'BTC',
        'amount' => 1.5,
        'locked_amount' => 0.5,
    ]);

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'ETH',
        'amount' => 10.0,
        'locked_amount' => 2.0,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'balance',
            'assets' => [
                '*' => ['symbol', 'amount', 'locked_amount', 'available'],
            ],
        ]);

    $data = $response->json();
    expect((float) $data['balance'])->toBe(5000.50);
    expect(count($data['assets']))->toBe(2);

    $btcAsset = collect($data['assets'])->firstWhere('symbol', 'BTC');
    expect((float) $btcAsset['amount'])->toBe(1.5);
    expect((float) $btcAsset['locked_amount'])->toBe(0.5);
    expect((float) $btcAsset['available'])->toBe(1.0); // 1.5 - 0.5
});

test('profile only shows assets with amount or locked amount', function () {
    $user = User::factory()->create();

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'BTC',
        'amount' => 1.0,
        'locked_amount' => 0,
    ]);

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'ETH',
        'amount' => 0,
        'locked_amount' => 0,
    ]);

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'USDT',
        'amount' => 0,
        'locked_amount' => 5.0,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $data = $response->json();
    expect(count($data['assets']))->toBe(2); // BTC and USDT, not ETH
});

test('unauthenticated user cannot access profile', function () {
    $response = $this->getJson('/api/profile');

    $response->assertStatus(401);
});
