<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A settled period of delivery fees owed to one driver.
 *
 * @property int $id
 * @property int $driver_id
 * @property int|null $paid_by
 * @property \Illuminate\Support\Carbon $period_start
 * @property \Illuminate\Support\Carbon $period_end
 * @property int $orders_count
 * @property string $amount
 * @property \Illuminate\Support\Carbon|null $paid_at
 */
class DriverPayout extends Model
{
    use HasFactory;

    protected $fillable = [
        'driver_id',
        'paid_by',
        'period_start',
        'period_end',
        'orders_count',
        'amount',
        'reference',
        'note',
        'paid_at',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'orders_count' => 'integer',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
