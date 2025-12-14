<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

class ProfileController extends Controller
{
    #[OA\Get(
        path: '/api/profile',
        summary: 'Get user profile',
        description: 'Returns the authenticated user\'s balance and assets',
        tags: ['Profile'],
        security: [['sanctum' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful response',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'balance', type: 'number', format: 'decimal', example: 10000.00),
                        new OA\Property(
                            property: 'assets',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'symbol', type: 'string', example: 'BTC'),
                                    new OA\Property(property: 'amount', type: 'number', format: 'decimal', example: 0.5),
                                    new OA\Property(property: 'locked_amount', type: 'number', format: 'decimal', example: 0.1),
                                    new OA\Property(property: 'available', type: 'number', format: 'decimal', example: 0.4),
                                ]
                            )
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function show(Request $request): JsonResponse
    {
        $user = Auth::user();

        $assets = $user->assets()
            ->where(function ($query) {
                $query->where('amount', '>', 0)
                    ->orWhere('locked_amount', '>', 0);
            })
            ->get()
            ->map(function (Asset $asset) {
                return [
                    'symbol' => $asset->symbol,
                    'amount' => $asset->amount,
                    'locked_amount' => $asset->locked_amount,
                    'available' => $asset->amount - $asset->locked_amount,
                ];
            });

        return response()->json([
            'user_id' => $user->id,
            'balance' => $user->balance,
            'assets' => $assets,
        ]);
    }
}
