<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trade extends Model
{
    /** @use HasFactory<\Database\Factories\OrderFillFactory> */
    use HasFactory;
    protected $fillable = [
        'taker_order_id',
        'maker_order_id',
        'price',
        'quantity',
    ];

    protected $casts = [
        'price' => 'decimal:8',
        'quantity' => 'decimal:8',
    ];

    public function takerOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'taker_order_id');
    }

    public function makerOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'maker_order_id');
    }
}
