<?php

use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\TradeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show']);

    // Orders with rate limiting
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store'])
        ->middleware('throttle:10,1'); // 10 orders per minute
    Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])
        ->middleware('throttle:20,1'); // 20 cancellations per minute

    // Trade history
    Route::get('/trades', [TradeController::class, 'index']);
    Route::get('/trades/{id}', [TradeController::class, 'show']);

    // Market data (public but requires auth for consistency)
    Route::get('/market/stats', [MarketController::class, 'stats']);
    Route::get('/market/ticker', [MarketController::class, 'ticker']);
    Route::get('/market/price-history', [\App\Http\Controllers\Api\PriceHistoryController::class, 'index']);
});
