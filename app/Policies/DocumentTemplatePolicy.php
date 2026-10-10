<?php

namespace App\Policies;

use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission;

class DocumentTemplatePolicy
{
    public function update(User $user, DocumentTemplate $template): bool
    {
        return $this->sameClinic($user, (int) $template->clinic_id)
            && $this->allows($user, $template->kind->permission());
    }

    public function issuePrescription(User $user, Patient $patient): bool
    {
        return $this->sameClinic($user, (int) $patient->clinic_id)
            && $this->allows($user, 'prescriptions.issue');
    }

    public function issueConsent(User $user, Patient $patient): bool
    {
        return $this->sameClinic($user, (int) $patient->clinic_id)
            && $this->allows($user, 'documents.issue');
    }

    private function sameClinic(User $user, int $clinicId): bool
    {
        return (int) $user->clinic_id === $clinicId;
    }

    private function allows(User $user, string $permission): bool
    {
        $exists = Permission::query()
            ->where('name', $permission)
            ->where('guard_name', 'web')
            ->exists();

        if (! $exists) {
            return false;
        }

        try {
            return $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
