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
        $clinicId = $this->resolveClinicId($actor, $auditable, $new);

        return AuditLog::query()->create([
            'clinic_id' => $clinicId,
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

    /**
     * @param  array<string, mixed>  $new
     */
    private function resolveClinicId(?User $actor, ?Model $auditable, array $new): int
    {
        if ($actor instanceof User && is_numeric($actor->getAttribute('clinic_id'))) {
            return (int) $actor->getAttribute('clinic_id');
        }

        if ($auditable !== null && is_numeric($auditable->getAttribute('clinic_id'))) {
            return (int) $auditable->getAttribute('clinic_id');
        }

        $email = $new['email'] ?? null;

        if (is_string($email) && $email !== '') {
            $user = User::query()
                ->withoutGlobalScope('clinic')
                ->where('email', $email)
                ->first();

            if ($user !== null && is_numeric($user->getAttribute('clinic_id'))) {
                return (int) $user->getAttribute('clinic_id');
            }
        }

        return 1;
    }
}
