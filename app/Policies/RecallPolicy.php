<?php

namespace App\Policies;

use App\Models\Recall;
use App\Models\User;

class RecallPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('recalls.view');
    }

    public function view(User $user, Recall $recall): bool
    {
        return $user->can('recalls.view') && (int) $recall->clinic_id === (int) $user->clinic_id;
    }

    public function manage(User $user, ?Recall $recall = null): bool
    {
        if (! $user->can('recalls.manage')) {
            return false;
        }

        if ($recall === null) {
            return true;
        }

        return (int) $recall->clinic_id === (int) $user->clinic_id;
    }
}
