<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $shop_name
 * @property string $phone
 * @property string $address
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_verified
 * @property int $point_balance
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Shop extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'shop_name',
        'phone',
        'address',
        'latitude',
        'longitude',
        'is_verified',
    ];

    /**
     * `point_balance` is deliberately absent: it is a cache of the
     * `point_transactions` ledger and only App\Services\PointsService may
     * move it.
     */
    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'is_verified' => 'boolean',
        'point_balance' => 'integer',
    ];

    /**
     * Relationship: Shop belongs to User
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relationship: Shop has many Orders
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Relationship: every movement of this shop's point balance, newest first.
     */
    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class)->latest();
    }

    /**
     * Shops at or below the operator's low-balance threshold — the ones about
     * to stop being able to create orders.
     */
    public function scopeLowBalance($query, ?int $threshold = null)
    {
        $threshold ??= (int) Setting::get('low_balance_threshold', 20);

        return $query->where('point_balance', '<=', $threshold);
    }

    public function canAfford(int $points): bool
    {
        return (int) $this->point_balance >= $points;
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
