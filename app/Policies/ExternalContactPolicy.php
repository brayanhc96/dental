<?php

namespace App\Policies;

use App\Models\ExternalContact;
use App\Models\User;

class ExternalContactPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lab_orders.view');
    }

    public function manage(User $user, ?ExternalContact $contact = null): bool
    {
        if (! $user->can('lab_orders.manage')) {
            return false;
        }

        if ($contact === null) {
            return true;
        }

        return (int) $contact->clinic_id === (int) $user->clinic_id;
    }
}
