<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payments.view') || $user->can('payments.create');
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->can('payments.view') || $user->can('payments.create');
    }

    public function create(User $user): bool
    {
        return $user->can('payments.create');
    }

    public function void(User $user, Payment $payment): bool
    {
        return $user->can('payments.void');
    }
}
