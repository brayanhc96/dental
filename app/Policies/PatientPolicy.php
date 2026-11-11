<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('patients.view');
    }

    public function view(User $user, Patient $patient): bool
    {
        return $user->can('patients.view');
    }

    public function create(User $user): bool
    {
        return $user->can('patients.create');
    }

    public function update(User $user, Patient $patient): bool
    {
        return $user->can('patients.update');
    }

    public function archive(User $user, Patient $patient): bool
    {
        return $user->can('patients.archive');
    }

    public function merge(User $user, Patient $patient): bool
    {
        return $user->can('patients.merge');
    }

    /** Banner de alertas (recepción y asistente, sin detalle clínico). */
    public function viewAlerts(User $user, Patient $patient): bool
    {
        return $user->can('clinical.alerts.view') || $user->can('clinical.view');
    }

    /** Odontograma y presupuesto: lectura para asistente (odontogram.view); escritura lo controla OdontogramPolicy. */
    public function viewOdontogram(User $user, Patient $patient): bool
    {
        return $user->can('clinical.view') || $user->can('odontogram.view');
    }

    /** Periodontograma (Brief L): lectura para asistente (periodontogram.view); escritura en PeriodontogramSnapshotPolicy. */
    public function viewPeriodontogram(User $user, Patient $patient): bool
    {
        return $user->can('periodontogram.view') || $user->can('periodontogram.edit');
    }

    public function viewClinical(User $user, Patient $patient): bool
    {
        return $user->can('clinical.view');
    }

    public function editClinical(User $user, Patient $patient): bool
    {
        return $user->can('clinical.edit');
    }

    public function registerPayment(User $user, Patient $patient): bool
    {
        return $user->can('payments.create');
    }
}
