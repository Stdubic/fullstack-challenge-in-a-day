<?php

namespace App\Events;

use App\Models\Trade;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderMatched implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Trade $trade
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('private-user.'.$this->trade->buyer_id),
            new PrivateChannel('private-user.'.$this->trade->seller_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.matched';
    }

    public function broadcastWith(): array
    {
        // Refresh to get latest balances after trade execution
        $this->trade->buyer->refresh();
        $this->trade->seller->refresh();

        return [
            'trade' => [
                'id' => $this->trade->id,
                'symbol' => $this->trade->symbol,
                'price' => $this->trade->price,
                'amount' => $this->trade->amount,
                'total_value' => $this->trade->total_value,
                'commission' => $this->trade->commission,
                'buy_order_id' => $this->trade->buy_order_id,
                'sell_order_id' => $this->trade->sell_order_id,
                'created_at' => $this->trade->created_at->toISOString(),
            ],
            'buyer' => [
                'id' => $this->trade->buyer_id,
                'balance' => $this->trade->buyer->balance,
            ],
            'seller' => [
                'id' => $this->trade->seller_id,
                'balance' => $this->trade->seller->balance,
            ],
        ];
    }
}
