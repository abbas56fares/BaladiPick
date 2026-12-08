<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One free order, on one day, for one shop.
 *
 * Counting these is how the daily allowance works — see
 * `App\Services\FreePointAllowance`, which is the only thing that should write
 * one.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $order_id
 * @property \Illuminate\Support\Carbon $used_on
 * @property \Illuminate\Support\Carbon|null $refunded_at
 */
class FreePointUse extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id',
        'order_id',
        'used_on',
        'refunded_at',
    ];

    protected $casts = [
        'used_on' => 'date',
        'refunded_at' => 'datetime',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function wasReturned(): bool
    {
        return $this->refunded_at !== null;
    }
}
