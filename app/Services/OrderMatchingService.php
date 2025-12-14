<?php

namespace App\Services;

use App\Events\OrderMatched;
use App\Models\Asset;
use App\Models\Order;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OrderMatchingService
{
    private const COMMISSION_RATE = 0.015; // 1.5%

    public function matchOrder(Order $newOrder): ?Trade
    {
        return DB::transaction(function () use ($newOrder) {
            // Lock the order for update
            $order = Order::lockForUpdate()->find($newOrder->id);

            if (! $order || ! $order->isOpen()) {
                return null;
            }

            $counterOrder = $this->findMatchingOrder($order);

            if (! $counterOrder) {
                return null;
            }

            // Lock both orders and users to prevent race conditions
            $counterOrder = Order::lockForUpdate()->find($counterOrder->id);
            $buyer = User::lockForUpdate()->find($order->isBuy() ? $order->user_id : $counterOrder->user_id);
            $seller = User::lockForUpdate()->find($order->isSell() ? $order->user_id : $counterOrder->user_id);

            if (! $counterOrder || ! $counterOrder->isOpen()) {
                return null;
            }

            return $this->executeTrade($order, $counterOrder, $buyer, $seller);
        }, 5); // Retry up to 5 times
    }

    private function findMatchingOrder(Order $order): ?Order
    {
        if ($order->isBuy()) {
            // Find first SELL order where sell.price <= buy.price AND amounts match exactly (Full Match Only)
            return Order::where('symbol', $order->symbol)
                ->where('side', Order::SIDE_SELL)
                ->where('status', Order::STATUS_OPEN)
                ->where('price', '<=', $order->price)
                ->where('amount', $order->amount) // Full Match Only - amounts must be equal
                ->orderBy('price', 'asc')
                ->orderBy('created_at', 'asc')
                ->first();
        } else {
            // Find first BUY order where buy.price >= sell.price AND amounts match exactly (Full Match Only)
            return Order::where('symbol', $order->symbol)
                ->where('side', Order::SIDE_BUY)
                ->where('status', Order::STATUS_OPEN)
                ->where('price', '>=', $order->price)
                ->where('amount', $order->amount) // Full Match Only - amounts must be equal
                ->orderBy('price', 'desc')
                ->orderBy('created_at', 'asc')
                ->first();
        }
    }

    private function executeTrade(Order $order1, Order $order2, User $buyer, User $seller): Trade
    {
        $buyOrder = $order1->isBuy() ? $order1 : $order2;
        $sellOrder = $order1->isSell() ? $order1 : $order2;

        // Full Match Only - verify amounts are equal (should already be filtered, but double-check for safety)
        if ($buyOrder->amount != $sellOrder->amount) {
            throw new \RuntimeException('Orders must have equal amounts for full match');
        }

        $price = $sellOrder->price; // Match at seller's price
        $amount = $buyOrder->amount; // Both amounts are equal (Full Match Only)
        $totalValue = $amount * $price;
        $commission = $totalValue * self::COMMISSION_RATE;

        // Update orders to filled
        $buyOrder->update(['status' => Order::STATUS_FILLED]);
        $sellOrder->update(['status' => Order::STATUS_FILLED]);

        // Release locked USD from buyer and deduct actual cost
        // The locked_value was already deducted when order was created
        // Now we need to: release it all, then deduct the actual cost
        $buyer->increment('balance', $buyOrder->locked_value);
        $buyer->decrement('balance', $totalValue + $commission);

        // Transfer USD to seller (minus commission from asset side)
        $seller->increment('balance', $totalValue - $commission);

        // Handle assets
        $buyerAsset = $this->getOrCreateAsset($buyer, $sellOrder->symbol);
        $sellerAsset = $this->getOrCreateAsset($seller, $sellOrder->symbol);

        // Release locked asset from seller
        $sellerAsset->decrement('locked_amount', $amount);
        // Transfer asset to buyer
        $buyerAsset->increment('amount', $amount);

        // Create trade record
        $trade = Trade::create([
            'buy_order_id' => $buyOrder->id,
            'sell_order_id' => $sellOrder->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'symbol' => $sellOrder->symbol,
            'price' => $price,
            'amount' => $amount,
            'total_value' => $totalValue,
            'commission' => $commission,
        ]);

        // Clear market cache after trade
        Cache::forget("market:stats:{$trade->symbol}:24");
        Cache::forget("market:ticker:{$trade->symbol}");
        Cache::forget("orderbook:{$trade->symbol}:all");
        Cache::forget("orderbook:{$trade->symbol}:buy");
        Cache::forget("orderbook:{$trade->symbol}:sell");

        // Broadcast event
        event(new OrderMatched($trade));

        return $trade;
    }

    private function getOrCreateAsset(User $user, string $symbol): Asset
    {
        return Asset::firstOrCreate(
            ['user_id' => $user->id, 'symbol' => $symbol],
            ['amount' => 0, 'locked_amount' => 0]
        );
    }
}
