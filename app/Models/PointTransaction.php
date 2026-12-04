<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per change to a shop's point balance. Append-only: a mistake is
 * corrected by writing an opposing row, never by editing or deleting one.
 *
 * @property int $id
 * @property int $shop_id
 * @property int|null $user_id
 * @property int|null $order_id
 * @property int $points
 * @property int $balance_after
 * @property string $reason
 * @property string|null $reference
 * @property string|null $note
 */
class PointTransaction extends Model
{
    use HasFactory;

    public const REASON_TOP_UP = 'top_up';

    public const REASON_SPEND = 'spend';

    public const REASON_REFUND = 'refund';

    public const REASON_ADJUSTMENT = 'adjustment';

    public const REASON_OPENING = 'opening_balance';

    protected $fillable = [
        'shop_id',
        'user_id',
        'order_id',
        'points',
        'balance_after',
        'reason',
        'reference',
        'note',
    ];

    protected $casts = [
        'points' => 'integer',
        'balance_after' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** The person who caused the change — operator for a top-up, shop owner for a spend. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isCredit(): bool
    {
        return $this->points > 0;
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_TOP_UP => 'Top-up',
            self::REASON_SPEND => 'Order',
            self::REASON_REFUND => 'Refund',
            self::REASON_ADJUSTMENT => 'Adjustment',
            self::REASON_OPENING => 'Opening balance',
            default => $this->reason,
        };
    }
}
