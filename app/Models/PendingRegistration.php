<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * A registration that has not proven its email address yet.
 *
 * Nothing here is an account. The `users` row, and the identity document that
 * goes with it, are only written once the code mailed to this address comes
 * back correct — so a bot that invents addresses leaves nothing behind but a
 * few hundred bytes that prune themselves.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password hashed
 * @property string $phone
 * @property string $timezone
 * @property string $role
 * @property string|null $vehicle_type
 * @property string $code_hash
 * @property \Illuminate\Support\Carbon $code_expires_at
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon $terms_accepted_at
 */
class PendingRegistration extends Model
{
    use MassPrunable;

    /** Wrong codes allowed on one registration before it has to start again. */
    public const MAX_ATTEMPTS = 5;

    /** How long a mailed code stays usable. */
    public const CODE_LIFETIME_MINUTES = 15;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'timezone',
        'role',
        'vehicle_type',
        'code_hash',
        'code_expires_at',
        'attempts',
        'email_verified_at',
        'terms_accepted_at',
    ];

    protected $hidden = [
        'password',
        'code_hash',
    ];

    protected $casts = [
        'code_expires_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'terms_accepted_at' => 'datetime',
        'attempts' => 'integer',
    ];

    /**
     * Abandoned registrations are deleted after a day.
     *
     * A day rather than the code's fifteen minutes: someone who starts on their
     * phone, loses the email and comes back in the evening can ask for a new
     * code instead of filling the form in again.
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }

    /**
     * Mint a fresh code, returning the plain digits to mail.
     *
     * The caller gets the only copy that is ever readable — the row keeps a
     * hash, exactly as the delivery OTP does.
     */
    public function issueCode(): string
    {
        $code = (string) random_int(100000, 999999);

        $this->forceFill([
            'code_hash' => Hash::make($code),
            'code_expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
            'attempts' => 0,
        ])->save();

        return $code;
    }

    public function codeHasExpired(): bool
    {
        return $this->code_expires_at->isPast();
    }

    public function hasRunOutOfAttempts(): bool
    {
        return $this->attempts >= self::MAX_ATTEMPTS;
    }

    public function emailIsVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** True when the submitted digits match, counting the attempt either way. */
    public function matchesCode(string $code): bool
    {
        $this->increment('attempts');

        return Hash::check($code, $this->code_hash);
    }

    /** The address with its local part mostly hidden, for the "we sent a code to…" line. */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

        $visible = mb_substr($local, 0, 2);

        return $visible.str_repeat('•', max(mb_strlen($local) - 2, 1)).'@'.$domain;
    }
}
