<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the operator did. Written by App\Services\AuditLogger, never edited.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array|null $changes
 * @property string|null $note
 * @property string|null $ip_address
 */
class AuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'changes',
        'note',
        'ip_address',
    ];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Human-readable action, e.g. "points.top_up" becomes "Points · top up". */
    public function actionLabel(): string
    {
        [$group, $verb] = array_pad(explode('.', $this->action, 2), 2, '');

        return ucfirst($group).' · '.str_replace('_', ' ', $verb);
    }
}
