<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Records what the operator did. Call it from the controller action that
 * performs the change, not from a model event — the point is to capture intent,
 * including the actions that touch no model at all.
 */
class AuditLogger
{
    public static function record(string $action, ?Model $subject = null, array $changes = [], ?string $note = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'changes' => $changes ?: null,
            'note' => $note,
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * Turn a model's pending changes into a {field: {from, to}} map, skipping
     * fields that did not actually move.
     */
    public static function diff(Model $model, array $fields): array
    {
        $changes = [];

        foreach ($fields as $field) {
            $from = $model->getOriginal($field);
            $to = $model->getAttribute($field);

            if ($from != $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }
}
