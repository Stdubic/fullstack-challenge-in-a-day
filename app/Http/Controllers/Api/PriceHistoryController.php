<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PriceHistoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $symbol = $request->query('symbol', 'BTC');
        $interval = $request->query('interval', '1h'); // 1m, 5m, 15m, 1h, 4h, 24h
        $limit = min($request->query('limit', 100), 500); // Max 500 points

        $cacheKey = "price:history:{$symbol}:{$interval}:{$limit}";

        $data = Cache::remember($cacheKey, 60, function () use ($symbol, $interval, $limit) {
            $hours = $this->getHoursForInterval($interval);
            $since = now()->subHours($hours);

            // Get trades grouped by time intervals
            $trades = Trade::where('symbol', $symbol)
                ->where('created_at', '>=', $since)
                ->orderBy('created_at', 'asc')
                ->get();

            if ($trades->isEmpty()) {
                return [
                    'symbol' => $symbol,
                    'interval' => $interval,
                    'data' => [],
                ];
            }

            // Group trades by interval
            $grouped = $this->groupTradesByInterval($trades, $interval);

            // Format for chart
            $chartData = [];
            foreach ($grouped as $timestamp => $group) {
                $prices = $group->pluck('price');
                $chartData[] = [
                    'time' => $timestamp,
                    'open' => $group->first()->price,
                    'high' => $prices->max(),
                    'low' => $prices->min(),
                    'close' => $group->last()->price,
                    'volume' => $group->sum('amount'),
                ];
            }

            // Limit to requested number of points
            if (count($chartData) > $limit) {
                $chartData = array_slice($chartData, -$limit);
            }

            return [
                'symbol' => $symbol,
                'interval' => $interval,
                'data' => $chartData,
            ];
        });

        return response()->json($data);
    }

    private function getHoursForInterval(string $interval): int
    {
        return match ($interval) {
            '1m' => 1,
            '5m' => 5,
            '15m' => 15,
            '1h' => 24,
            '4h' => 96,
            '24h' => 720, // 30 days
            default => 24,
        };
    }

    private function groupTradesByInterval($trades, string $interval)
    {
        $grouped = collect();

        foreach ($trades as $trade) {
            $timestamp = $this->roundToInterval($trade->created_at, $interval);
            if (! $grouped->has($timestamp)) {
                $grouped->put($timestamp, collect());
            }
            $grouped->get($timestamp)->push($trade);
        }

        return $grouped;
    }

    private function roundToInterval($datetime, string $interval): string
    {
        $date = $datetime->copy();

        return match ($interval) {
            '1m' => $date->startOfMinute()->toISOString(),
            '5m' => $date->startOfMinute()->minute(floor($date->minute / 5) * 5)->toISOString(),
            '15m' => $date->startOfMinute()->minute(floor($date->minute / 15) * 15)->toISOString(),
            '1h' => $date->startOfHour()->toISOString(),
            '4h' => $date->startOfHour()->hour(floor($date->hour / 4) * 4)->toISOString(),
            '24h' => $date->startOfDay()->toISOString(),
            default => $date->startOfHour()->toISOString(),
        };
    }
}
