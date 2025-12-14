<?php

use App\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('profile returns zero balance for new user', function () {
    $user = User::factory()->create(['balance' => 0]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
    expect((float) $response->json('balance'))->toBe(0.0);
    expect($response->json('assets'))->toBe([]);
});

test('profile handles user with very large balance', function () {
    $user = User::factory()->create(['balance' => 999999999.99999999]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
    expect((float) $response->json('balance'))->toBe(999999999.99999999);
});

test('profile correctly calculates available asset amount', function () {
    $user = User::factory()->create();

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'BTC',
        'amount' => 10.0,
        'locked_amount' => 3.5,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
    $btcAsset = collect($response->json('assets'))->firstWhere('symbol', 'BTC');
    expect((float) $btcAsset['available'])->toBe(6.5); // 10.0 - 3.5
});

test('profile excludes assets with zero amount and zero locked', function () {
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
        'locked_amount' => 0, // Should be excluded
    ]);

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'USDT',
        'amount' => 0,
        'locked_amount' => 5.0, // Should be included
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
    $assets = $response->json('assets');
    expect(count($assets))->toBe(2); // BTC and USDT, not ETH
    expect(collect($assets)->pluck('symbol'))->toContain('BTC', 'USDT');
    expect(collect($assets)->pluck('symbol'))->not->toContain('ETH');
});

test('profile handles multiple assets correctly', function () {
    $user = User::factory()->create();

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

    Asset::create([
        'user_id' => $user->id,
        'symbol' => 'USDT',
        'amount' => 0,
        'locked_amount' => 100.0,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/profile');

    $response->assertStatus(200);
    $assets = $response->json('assets');
    expect(count($assets))->toBe(3);

    $btc = collect($assets)->firstWhere('symbol', 'BTC');
    $eth = collect($assets)->firstWhere('symbol', 'ETH');
    $usdt = collect($assets)->firstWhere('symbol', 'USDT');

    expect((float) $btc['amount'])->toBe(1.5);
    expect((float) $btc['available'])->toBe(1.0);
    expect((float) $eth['amount'])->toBe(10.0);
    expect((float) $eth['available'])->toBe(8.0);
    expect((float) $usdt['locked_amount'])->toBe(100.0);
});
