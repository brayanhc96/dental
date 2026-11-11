<?php

namespace App\Policies;

use App\Models\LabOrder;
use App\Models\User;

class LabOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lab_orders.view');
    }

    public function view(User $user, LabOrder $order): bool
    {
        return $user->can('lab_orders.view') && (int) $order->clinic_id === (int) $user->clinic_id;
    }

    public function manage(User $user, ?LabOrder $order = null): bool
    {
        if (! $user->can('lab_orders.manage')) {
            return false;
        }

        if ($order === null) {
            return true;
        }

        return (int) $order->clinic_id === (int) $user->clinic_id;
    }

    public function download(User $user, LabOrder $order): bool
    {
        return $this->view($user, $order);
    }
}
