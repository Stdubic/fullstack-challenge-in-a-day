<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasFactory;

    const STATUS_OPEN = 1;

    const STATUS_FILLED = 2;

    const STATUS_CANCELLED = 3;

    const SIDE_BUY = 'buy';

    const SIDE_SELL = 'sell';

    protected $fillable = [
        'user_id',
        'symbol',
        'side',
        'price',
        'amount',
        'locked_value',
        'status',
    ];

    protected $casts = [
        'price' => 'decimal:8',
        'amount' => 'decimal:8',
        'locked_value' => 'decimal:8',
        'status' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isBuy(): bool
    {
        return $this->side === self::SIDE_BUY;
    }

    public function isSell(): bool
    {
        return $this->side === self::SIDE_SELL;
    }
}
