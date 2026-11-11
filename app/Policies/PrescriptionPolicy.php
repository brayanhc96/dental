<?php

namespace App\Policies;

use App\Enums\PrescriptionStatus;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission;

class PrescriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'prescriptions.view');
    }

    public function view(User $user, Prescription $prescription): bool
    {
        return $this->sameClinic($user, (int) $prescription->clinic_id)
            && $this->allows($user, 'prescriptions.view');
    }

    public function create(User $user, Patient $patient): bool
    {
        return $this->sameClinic($user, (int) $patient->clinic_id)
            && $this->allows($user, 'prescriptions.issue');
    }

    public function update(User $user, Prescription $prescription): bool
    {
        return $this->sameClinic($user, (int) $prescription->clinic_id)
            && $this->allows($user, 'prescriptions.issue')
            && $prescription->status === PrescriptionStatus::Draft;
    }

    public function issue(User $user, Prescription $prescription): bool
    {
        return $this->update($user, $prescription);
    }

    public function void(User $user, Prescription $prescription): bool
    {
        return $this->sameClinic($user, (int) $prescription->clinic_id)
            && $this->allows($user, 'prescriptions.issue')
            && $prescription->status === PrescriptionStatus::Issued;
    }

    public function downloadPdf(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription)
            && $prescription->status === PrescriptionStatus::Issued;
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
