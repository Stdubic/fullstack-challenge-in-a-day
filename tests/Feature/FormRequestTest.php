<?php

use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\GetMarketStatsRequest;
use App\Http\Requests\GetTradesRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Mockery as M;

uses(RefreshDatabase::class);

test('StoreOrderRequest validates required fields', function () {
    $request = new StoreOrderRequest;
    $rules = $request->rules();

    $validator = Validator::make([], $rules);
    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('symbol'))->toBeTrue();
    expect($validator->errors()->has('side'))->toBeTrue();
    expect($validator->errors()->has('price'))->toBeTrue();
    expect($validator->errors()->has('amount'))->toBeTrue();
});

test('StoreOrderRequest validates symbol values', function () {
    $request = new StoreOrderRequest;
    $rules = $request->rules();

    $validator = Validator::make([
        'symbol' => 'INVALID',
        'side' => 'buy',
        'price' => 50000,
        'amount' => 0.1,
    ], $rules);

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('symbol'))->toBeTrue();
});

test('StoreOrderRequest validates side values', function () {
    $request = new StoreOrderRequest;
    $rules = $request->rules();

    $validator = Validator::make([
        'symbol' => 'BTC',
        'side' => 'invalid',
        'price' => 50000,
        'amount' => 0.1,
    ], $rules);

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('side'))->toBeTrue();
});

test('StoreOrderRequest validates price is numeric and positive', function () {
    $request = new StoreOrderRequest;
    $rules = $request->rules();

    // Negative price
    $validator = Validator::make([
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => -100,
        'amount' => 0.1,
    ], $rules);

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('price'))->toBeTrue();

    // Zero price
    $validator = Validator::make([
        'symbol' => 'BTC',
        'side' => 'buy',
        'price' => 0,
        'amount' => 0.1,
    ], $rules);

    expect($validator->fails())->toBeTrue();
});

test('StoreOrderRequest normalizes symbol and side', function () {
    $request = StoreOrderRequest::create('/api/orders', 'POST', [
        'symbol' => 'btc',
        'side' => 'BUY',
        'price' => 50000,
        'amount' => 0.1,
    ]);

    $request->setContainer(app());
    $request->validateResolved();

    expect($request->symbol)->toBe('BTC');
    expect($request->side)->toBe('buy');
});

test('GetTradesRequest validates limit range', function () {
    $request = new GetTradesRequest;
    $rules = $request->rules();

    // Limit too high
    $validator = Validator::make(['limit' => 200], $rules);
    expect($validator->fails())->toBeTrue();

    // Limit too low
    $validator = Validator::make(['limit' => 0], $rules);
    expect($validator->fails())->toBeTrue();

    // Valid limit
    $validator = Validator::make(['limit' => 50], $rules);
    expect($validator->fails())->toBeFalse();
});

test('GetTradesRequest validates date range', function () {
    $request = new GetTradesRequest;
    $rules = $request->rules();

    // To date before from date
    $validator = Validator::make([
        'from' => '2024-12-01',
        'to' => '2024-11-01',
    ], $rules);

    expect($validator->fails())->toBeTrue();
});

test('GetMarketStatsRequest validates hours range', function () {
    $request = new GetMarketStatsRequest;
    $rules = $request->rules();

    // Hours too high
    $validator = Validator::make(['hours' => 1000], $rules);
    expect($validator->fails())->toBeTrue();

    // Valid hours
    $validator = Validator::make(['hours' => 24], $rules);
    expect($validator->fails())->toBeFalse();
});

test('CancelOrderRequest authorizes only order owner', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $order = Order::factory()->create([
        'user_id' => $user1->id,
        'status' => Order::STATUS_OPEN,
    ]);

    // User1 should be authorized - use a mock route that returns the id
    $request1 = CancelOrderRequest::create("/api/orders/{$order->id}/cancel", 'POST', []);
    $request1->setContainer(app());
    $request1->setUserResolver(fn () => $user1);
    $mockRoute1 = M::mock(\Illuminate\Routing\Route::class);
    $mockRoute1->shouldReceive('parameter')->with('id', null)->andReturn($order->id);
    $request1->setRouteResolver(fn () => $mockRoute1);

    expect($request1->authorize())->toBeTrue();

    // User2 should not be authorized
    $request2 = CancelOrderRequest::create("/api/orders/{$order->id}/cancel", 'POST', []);
    $request2->setContainer(app());
    $request2->setUserResolver(fn () => $user2);
    $mockRoute2 = M::mock(\Illuminate\Routing\Route::class);
    $mockRoute2->shouldReceive('parameter')->with('id', null)->andReturn($order->id);
    $request2->setRouteResolver(fn () => $mockRoute2);

    expect($request2->authorize())->toBeFalse();
});

test('CancelOrderRequest validates order exists and is open', function () {
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'status' => Order::STATUS_FILLED, // Already filled
    ]);

    $request = CancelOrderRequest::create("/api/orders/{$order->id}/cancel", 'POST', []);
    $request->setContainer(app());
    $request->setUserResolver(fn () => $user);
    $mockRoute = M::mock(\Illuminate\Routing\Route::class);
    $mockRoute->shouldReceive('parameter')->with('id', null)->andReturn($order->id);
    $request->setRouteResolver(fn () => $mockRoute);

    // Since authorization checks if order is open, a filled order should fail authorization
    expect($request->authorize())->toBeFalse();
});
