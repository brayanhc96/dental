<?php

namespace App\Policies;

use App\Models\OdontogramFinding;
use App\Models\User;

class OdontogramFindingPolicy
{
    public function voidFinding(User $user, OdontogramFinding $finding): bool
    {
        return $user->can('odontogram.void_finding');
    }
}
