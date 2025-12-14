<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GetTradesRequest;
use App\Models\Trade;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class TradeController extends Controller
{
    public function index(GetTradesRequest $request): JsonResponse
    {
        $user = Auth::user();

        $query = Trade::where(function ($q) use ($user) {
            $q->where('buyer_id', $user->id)
                ->orWhere('seller_id', $user->id);
        });

        // Filter by symbol
        if ($request->has('symbol')) {
            $query->where('symbol', $request->symbol);
        }

        // Filter by date range
        if ($request->has('from')) {
            $query->where('created_at', '>=', $request->from);
        }
        if ($request->has('to')) {
            $query->where('created_at', '<=', $request->to);
        }

        // Pagination
        $perPage = min($request->get('limit', 50), 100); // Max 100 per page
        $trades = $query->with(['buyOrder', 'sellOrder', 'buyer', 'seller'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        $formattedTrades = collect($trades->items())->map(function ($trade) use ($user) {
            return [
                'id' => $trade->id,
                'symbol' => $trade->symbol,
                'price' => $trade->price,
                'amount' => $trade->amount,
                'total_value' => $trade->total_value,
                'commission' => $trade->commission,
                'side' => $trade->buyer_id === $user->id ? 'buy' : 'sell',
                'counterparty' => $trade->buyer_id === $user->id
                    ? $trade->seller->name
                    : $trade->buyer->name,
                'created_at' => $trade->created_at->toISOString(),
            ];
        });

        return response()->json([
            'trades' => $formattedTrades->values()->all(),
            'pagination' => [
                'current_page' => $trades->currentPage(),
                'last_page' => $trades->lastPage(),
                'per_page' => $trades->perPage(),
                'total' => $trades->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $user = Auth::user();

        $trade = Trade::where(function ($q) use ($user) {
            $q->where('buyer_id', $user->id)
                ->orWhere('seller_id', $user->id);
        })->with(['buyOrder', 'sellOrder', 'buyer', 'seller'])
            ->findOrFail($id);

        return response()->json([
            'trade' => [
                'id' => $trade->id,
                'symbol' => $trade->symbol,
                'price' => $trade->price,
                'amount' => $trade->amount,
                'total_value' => $trade->total_value,
                'commission' => $trade->commission,
                'side' => $trade->buyer_id === $user->id ? 'buy' : 'sell',
                'counterparty' => $trade->buyer_id === $user->id
                    ? $trade->seller->name
                    : $trade->buyer->name,
                'created_at' => $trade->created_at->toISOString(),
            ],
        ]);
    }
}
