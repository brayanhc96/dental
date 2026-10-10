<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;

class CashSessionPolicy
{
    public function manage(User $user): bool
    {
        return $user->can('cash.open_close');
    }

    public function close(User $user, CashSession $session): bool
    {
        return $user->can('cash.open_close')
            && ((int) $session->opened_by === (int) $user->id || $user->can('users.manage'));
    }
}
