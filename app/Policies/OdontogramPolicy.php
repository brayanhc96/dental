<?php

namespace App\Policies;

use App\Models\Odontogram;
use App\Models\User;

class OdontogramPolicy
{
    public function view(User $user, Odontogram $odontogram): bool
    {
        // Lectura: odontólogo y admin (clinical.view) o asistente con odontogram.view (solo lectura).
        return $user->can('clinical.view') || $user->can('odontogram.view');
    }

    public function create(User $user): bool
    {
        return $user->can('odontogram.edit');
    }

    public function update(User $user, Odontogram $odontogram): bool
    {
        return $user->can('odontogram.edit');
    }

    public function close(User $user, Odontogram $odontogram): bool
    {
        return $user->can('odontogram.close');
    }
}
