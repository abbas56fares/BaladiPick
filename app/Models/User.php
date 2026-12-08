<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string|null $timezone
 * @property string $role
 * @property bool $verified
 * @property int|null $cancellation_count
 * @property \Illuminate\Support\Carbon|null $cooldown_all_until
 * @property string|null $id_document_path
 * @property string|null $vehicle_type
 * @property string|null $license_number
 * @property float|null $latitude
 * @property float|null $longitude
 * @property string|null $address
 * @property string|null $shop_name
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'timezone',
        'role',
        'vehicle_type',
        'verified',
        'cancellation_count',
        'cooldown_all_until',
        'id_document_path',
        'license_number',
        'latitude',
        'longitude',
        'is_demo',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'verified' => 'boolean',
            'terms_accepted_at' => 'datetime',
            'subscription_due_at' => 'datetime',
            'subscription_disabled_at' => 'datetime',
            'is_demo' => 'boolean',
            'cooldown_all_until' => 'datetime',
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
        ];
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is shop
     */
    public function isShop(): bool
    {
        return $this->role === 'shop';
    }

    /**
     * Check if user is delivery
     */
    public function isDelivery(): bool
    {
        return $this->role === 'delivery';
    }

    /**
     * Relationship: User has one Shop
     */
    public function shop()
    {
        return $this->hasOne(Shop::class);
    }

    /**
     * Relationship: Delivery user has many orders
     */
    public function deliveryOrders()
    {
        return $this->hasMany(Order::class, 'delivery_id');
    }

    /**
     * Relationship: User sends notifications
     */
    public function sentNotifications()
    {
        return $this->hasMany(Notification::class, 'sender_id');
    }

    /**
     * Relationship: User receives notifications
     */
    public function receivedNotifications()
    {
        return $this->hasMany(Notification::class, 'receiver_id');
    }

    /**
     * Relationship: settled payout periods for a delivery driver.
     */
    public function payouts()
    {
        return $this->hasMany(DriverPayout::class, 'driver_id')->latest('period_end');
    }

    /**
     * Relationship: operator actions this user performed.
     */
    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class)->latest();
    }

    /**
     * True while a cancellation cooldown is still running. Until Phase 10 this
     * was enforced in controllers with no way to see or lift it.
     */
    public function isOnCooldown(): bool
    {
        return $this->cooldown_all_until !== null && now()->lessThan($this->cooldown_all_until);
    }

    /**
     * Drivers past the cancellation limit need an operator to release them
     * rather than waiting out an ever-growing cooldown.
     */
    public function needsCooldownRelease(): bool
    {
        $limit = (int) Setting::get('max_cancellations_before_lockout', 5);

        return $this->isDelivery() && (int) $this->cancellation_count >= $limit;
    }

    /**
     * The monthly fees this driver has paid.
     */
    public function driverSubscriptions()
    {
        return $this->hasMany(DriverSubscription::class)->latest('period_end');
    }

    /**
     * True when an unpaid monthly fee is stopping this driver working.
     *
     * Separate from `verified`, which means the operator has seen their
     * identity document — a late payment should not undo that.
     */
    public function subscriptionBlocked(): bool
    {
        return $this->subscription_disabled_at !== null;
    }

    public function isDemo(): bool
    {
        return (bool) $this->is_demo;
    }

    /** Initials for the avatar in the UI, without pulling in a helper. */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];

        return strtoupper(implode('', array_map(
            fn ($part) => mb_substr($part, 0, 1),
            array_slice(array_filter($parts), 0, 2)
        ))) ?: '?';
    }
}
