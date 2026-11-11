<?php

namespace App\Policies;

use App\Models\PeriodontogramSnapshot;
use App\Models\User;

/** Periodontograma: lectura con periodontogram.view (asistente); captura, cierre y descarte con periodontogram.edit. */
class PeriodontogramSnapshotPolicy
{
    public function view(User $user, PeriodontogramSnapshot $snapshot): bool
    {
        return $user->can('periodontogram.view') || $user->can('periodontogram.edit');
    }

    public function create(User $user): bool
    {
        return $user->can('periodontogram.edit');
    }

    public function update(User $user, PeriodontogramSnapshot $snapshot): bool
    {
        return $user->can('periodontogram.edit');
    }

    public function delete(User $user, PeriodontogramSnapshot $snapshot): bool
    {
        return $user->can('periodontogram.edit');
    }
}
