<?php

namespace App\Policies;

use App\Models\TreatmentPlan;
use App\Models\User;

class TreatmentPlanPolicy
{
    public function view(User $user, TreatmentPlan $plan): bool
    {
        return $user->can('plans.view');
    }

    public function create(User $user): bool
    {
        return $user->can('plans.manage');
    }

    public function update(User $user, TreatmentPlan $plan): bool
    {
        return $user->can('plans.manage');
    }

    public function close(User $user, TreatmentPlan $plan): bool
    {
        return $user->can('plans.manage') && $user->can('quotes.manage');
    }
}
