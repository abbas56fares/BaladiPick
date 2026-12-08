<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One month of driver subscription, paid.
 *
 * Append-only: a mistake is corrected by recording another row, never by
 * editing one — the same discipline as `point_transactions`, and for the same
 * reason. This is the record of money received.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $recorded_by
 * @property string $amount
 * @property \Illuminate\Support\Carbon $period_start
 * @property \Illuminate\Support\Carbon $period_end
 * @property \Illuminate\Support\Carbon $paid_at
 * @property string|null $reference
 * @property string|null $note
 */
class DriverSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'recorded_by',
        'amount',
        'period_start',
        'period_end',
        'paid_at',
        'reference',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'period_start' => 'date',
        'period_end' => 'date',
        'paid_at' => 'datetime',
    ];

    /** The driver the period belongs to. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** The operator who recorded the payment. */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('j M Y').' — '.$this->period_end->format('j M Y');
    }
}
