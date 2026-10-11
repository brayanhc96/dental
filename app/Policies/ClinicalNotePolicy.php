<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClinicalNote;
use App\Models\User;

class ClinicalNotePolicy
{
    public function view(User $user, ClinicalNote $note): bool
    {
        return $user->can('clinical.view');
    }

    public function create(User $user): bool
    {
        if ($user->hasRole(UserRole::Assistant->value)) {
            return true;
        }

        return $user->can('clinical.edit');
    }

    public function update(User $user, ClinicalNote $note): bool
    {
        return $user->can('clinical.edit');
    }

    public function sign(User $user, ClinicalNote $note): bool
    {
        return $user->hasRole(UserRole::Dentist->value);
    }

    public function delete(User $user, ClinicalNote $note): bool
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return true;
        }

        if ($user->hasRole(UserRole::Dentist->value) && $user->can('clinical.edit')) {
            return true;
        }

        return false;
    }
}
