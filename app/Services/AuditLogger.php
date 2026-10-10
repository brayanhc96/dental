<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(string $action, ?Model $auditable = null, array $old = [], array $new = []): AuditLog
    {
        $actor = auth()->user();
        $agent = request()->userAgent();

        return AuditLog::query()->create([
            'actor_type' => $actor instanceof User ? 'user' : 'system',
            'user_id' => $actor instanceof User ? $actor->id : null,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'ip' => request()->ip(),
            'user_agent' => is_string($agent) && $agent !== '' ? substr($agent, 0, 255) : null,
        ]);
    }
}
