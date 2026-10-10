<?php

namespace App\Policies;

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
        return $user->can('clinical.edit');
    }

    public function update(User $user, ClinicalNote $note): bool
    {
        return $user->can('clinical.edit');
    }

    public function delete(User $user, ClinicalNote $note): bool
    {
        return $user->can('clinical.edit');
    }
}
