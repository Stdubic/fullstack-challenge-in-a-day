<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Asset;
use App\Models\Order;
use App\Services\OrderMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class OrderController extends Controller
{
    public function __construct(
        private OrderMatchingService $matchingService
    ) {}

    #[OA\Get(
        path: '/api/orders',
        summary: 'Get orders',
        description: 'Get orderbook (open orders) or user\'s orders',
        tags: ['Orders'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'symbol', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['BTC', 'ETH'])),
            new OA\Parameter(name: 'my_orders', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'side', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['buy', 'sell'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'List of orders',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'id', type: 'integer'),
                            new OA\Property(property: 'symbol', type: 'string'),
                            new OA\Property(property: 'side', type: 'string', enum: ['buy', 'sell']),
                            new OA\Property(property: 'price', type: 'number', format: 'decimal'),
                            new OA\Property(property: 'amount', type: 'number', format: 'decimal'),
                            new OA\Property(property: 'status', type: 'integer'),
                        ]
                    )
                )
            ),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $symbol = $request->query('symbol');
        $myOrders = $request->query('my_orders', false);

        // Cache orderbook data (not user-specific orders)
        if (! $myOrders) {
            $cacheKey = "orderbook:{$symbol}:".($request->query('side') ?? 'all');
            $orders = Cache::remember($cacheKey, 2, function () use ($request, $symbol) {
                $query = Order::where('status', Order::STATUS_OPEN)
                    ->orderBy('price', $request->query('side') === 'sell' ? 'asc' : 'desc')
                    ->orderBy('created_at', 'asc');

                if ($symbol) {
                    $query->where('symbol', $symbol);
                }

                return $query->get()->map(function (Order $order) {
                    return [
                        'id' => $order->id,
                        'user_id' => $order->user_id,
                        'symbol' => $order->symbol,
                        'side' => $order->side,
                        'price' => $order->price,
                        'amount' => $order->amount,
                        'status' => $order->status,
                        'created_at' => $order->created_at->toISOString(),
                    ];
                });
            });

            return response()->json($orders);
        }

        // User-specific orders (not cached)
        $query = Order::where('user_id', Auth::id())
            ->orderBy('created_at', 'desc');

        if ($symbol) {
            $query->where('symbol', $symbol);
        }

        $orders = $query->get()->map(function (Order $order) {
            return [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'symbol' => $order->symbol,
                'side' => $order->side,
                'price' => $order->price,
                'amount' => $order->amount,
                'status' => $order->status,
                'created_at' => $order->created_at->toISOString(),
            ];
        });

        return response()->json($orders);
    }

    #[OA\Post(
        path: '/api/orders',
        summary: 'Create a limit order',
        description: 'Create a new buy or sell limit order',
        tags: ['Orders'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['symbol', 'side', 'price', 'amount'],
                properties: [
                    new OA\Property(property: 'symbol', type: 'string', enum: ['BTC', 'ETH'], example: 'BTC'),
                    new OA\Property(property: 'side', type: 'string', enum: ['buy', 'sell'], example: 'buy'),
                    new OA\Property(property: 'price', type: 'number', format: 'decimal', example: 50000.00),
                    new OA\Property(property: 'amount', type: 'number', format: 'decimal', example: 0.1),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Order created successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'order', type: 'object'),
                    ]
                )
            ),
            new OA\Response(response: 400, description: 'Insufficient balance or assets'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $user = Auth::user();
        $user->refresh(); // Ensure we have the latest balance

        return DB::transaction(function () use ($request, $user) {
            if ($request->side === 'buy') {
                $totalCost = $request->price * $request->amount;

                if ($user->balance < $totalCost) {
                    return response()->json([
                        'error' => 'Insufficient balance',
                    ], 400);
                }

                // Lock USD
                $user->decrement('balance', $totalCost);

                $order = Order::create([
                    'user_id' => $user->id,
                    'symbol' => $request->symbol,
                    'side' => 'buy',
                    'price' => $request->price,
                    'amount' => $request->amount,
                    'locked_value' => $totalCost,
                    'status' => Order::STATUS_OPEN,
                ]);
            } else {
                $asset = $user->getAsset($request->symbol);

                if (! $asset || $asset->amount < $request->amount) {
                    return response()->json([
                        'error' => 'Insufficient asset amount',
                    ], 400);
                }

                // Lock asset
                $asset->increment('locked_amount', $request->amount);
                $asset->decrement('amount', $request->amount);

                $order = Order::create([
                    'user_id' => $user->id,
                    'symbol' => $request->symbol,
                    'side' => 'sell',
                    'price' => $request->price,
                    'amount' => $request->amount,
                    'locked_value' => 0,
                    'status' => Order::STATUS_OPEN,
                ]);
            }

            // Try to match immediately (synchronous for immediate feedback)
            // In production, you might want to dispatch to queue: MatchOrderJob::dispatch($order);
            $this->matchingService->matchOrder($order);

            // Clear orderbook cache after order creation
            Cache::forget("orderbook:{$order->symbol}:all");
            Cache::forget("orderbook:{$order->symbol}:buy");
            Cache::forget("orderbook:{$order->symbol}:sell");

            // Refresh order to get updated status
            $order->refresh();

            return response()->json([
                'message' => 'Order created successfully',
                'order' => [
                    'id' => $order->id,
                    'symbol' => $order->symbol,
                    'side' => $order->side,
                    'price' => $order->price,
                    'amount' => $order->amount,
                    'status' => $order->status,
                    'created_at' => $order->created_at->toISOString(),
                ],
            ], 201);
        });
    }

    public function cancel(CancelOrderRequest $request, int $id): JsonResponse
    {
        $order = Order::where('user_id', Auth::id())
            ->where('id', $id)
            ->where('status', Order::STATUS_OPEN)
            ->firstOrFail();

        return DB::transaction(function () use ($order) {
            $user = Auth::user();

            if ($order->isBuy()) {
                // Release locked USD
                $user->increment('balance', $order->locked_value);
            } else {
                // Release locked asset
                $asset = $user->getAsset($order->symbol);
                if ($asset) {
                    $asset->decrement('locked_amount', $order->amount);
                    $asset->increment('amount', $order->amount);
                }
            }

            $order->update(['status' => Order::STATUS_CANCELLED]);

            // Clear orderbook cache after cancellation
            Cache::forget("orderbook:{$order->symbol}:all");
            Cache::forget("orderbook:{$order->symbol}:buy");
            Cache::forget("orderbook:{$order->symbol}:sell");

            return response()->json([
                'message' => 'Order cancelled successfully',
            ]);
        });
    }
}
