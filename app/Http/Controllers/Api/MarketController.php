<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GetMarketStatsRequest;
use App\Models\Order;
use App\Models\Trade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class MarketController extends Controller
{
    #[OA\Get(
        path: '/api/market/stats',
        summary: 'Get market statistics',
        description: 'Get 24h market statistics including volume, high/low, and price changes',
        tags: ['Market'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'symbol', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['BTC', 'ETH']), example: 'BTC'),
            new OA\Parameter(name: 'hours', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), example: 24),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Market statistics',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'symbol', type: 'string'),
                        new OA\Property(property: 'last_price', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'high', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'low', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'volume', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'volume_usd', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'price_change_percent', type: 'number', format: 'decimal'),
                    ]
                )
            ),
        ]
    )]
    public function stats(GetMarketStatsRequest $request): JsonResponse
    {
        $symbol = $request->query('symbol', 'BTC');
        $hours = $request->query('hours', 24);

        $cacheKey = "market:stats:{$symbol}:{$hours}";

        $data = Cache::remember($cacheKey, 5, function () use ($symbol, $hours) {
            $since = now()->subHours($hours);

            // Get trades in the last 24 hours
            $trades = Trade::where('symbol', $symbol)
                ->where('created_at', '>=', $since)
                ->get();

            if ($trades->isEmpty()) {
                return [
                    'symbol' => $symbol,
                    'period_hours' => $hours,
                    'last_price' => null,
                    'high' => null,
                    'low' => null,
                    'volume' => 0,
                    'volume_usd' => 0,
                    'price_change' => null,
                    'price_change_percent' => null,
                    'trade_count' => 0,
                ];
            }

            $lastTrade = $trades->sortByDesc('created_at')->first();
            $firstTrade = $trades->sortBy('created_at')->first();

            $high = $trades->max('price');
            $low = $trades->min('price');
            $volume = $trades->sum('amount');
            $volumeUsd = $trades->sum('total_value');
            $lastPrice = $lastTrade->price;
            $firstPrice = $firstTrade->price;
            $priceChange = $lastPrice - $firstPrice;
            $priceChangePercent = $firstPrice > 0
                ? (($priceChange / $firstPrice) * 100)
                : 0;

            return [
                'symbol' => $symbol,
                'period_hours' => $hours,
                'last_price' => $lastPrice,
                'high' => $high,
                'low' => $low,
                'volume' => $volume,
                'volume_usd' => $volumeUsd,
                'price_change' => $priceChange,
                'price_change_percent' => round($priceChangePercent, 2),
                'trade_count' => $trades->count(),
            ];
        });

        return response()->json($data);
    }

    #[OA\Get(
        path: '/api/market/ticker',
        summary: 'Get market ticker',
        description: 'Get real-time ticker data including last price, best bid/ask, and spread',
        tags: ['Market'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'symbol', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['BTC', 'ETH']), example: 'BTC'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Ticker data',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'symbol', type: 'string'),
                        new OA\Property(property: 'last_price', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'best_bid', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'best_ask', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'spread', type: 'number', format: 'decimal'),
                        new OA\Property(property: 'spread_percent', type: 'number', format: 'decimal'),
                    ]
                )
            ),
        ]
    )]
    public function ticker(Request $request): JsonResponse
    {
        $symbol = $request->query('symbol', 'BTC');
        $cacheKey = "market:ticker:{$symbol}";

        $data = Cache::remember($cacheKey, 2, function () use ($symbol) {
            // Get last trade
            $lastTrade = Trade::where('symbol', $symbol)
                ->latest('created_at')
                ->first();

            // Get best bid (highest buy order)
            $bestBid = Order::where('symbol', $symbol)
                ->where('side', 'buy')
                ->where('status', Order::STATUS_OPEN)
                ->orderBy('price', 'desc')
                ->first();

            // Get best ask (lowest sell order)
            $bestAsk = Order::where('symbol', $symbol)
                ->where('side', 'sell')
                ->where('status', Order::STATUS_OPEN)
                ->orderBy('price', 'asc')
                ->first();

            $spread = null;
            $spreadPercent = null;
            if ($bestBid && $bestAsk) {
                $spread = $bestAsk->price - $bestBid->price;
                $spreadPercent = ($spread / $bestBid->price) * 100;
            }

            return [
                'symbol' => $symbol,
                'last_price' => $lastTrade?->price,
                'best_bid' => $bestBid?->price,
                'best_ask' => $bestAsk?->price,
                'spread' => $spread,
                'spread_percent' => $spreadPercent ? round($spreadPercent, 4) : null,
                'updated_at' => now()->toISOString(),
            ];
        });

        return response()->json($data);
    }
}
