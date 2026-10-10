<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        return $this->sees($user, $appointment);
    }

    public function create(User $user): bool
    {
        return $user->can('appointments.manage');
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $user->can('appointments.manage') && $this->sees($user, $appointment);
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }

    public function transition(User $user, Appointment $appointment): bool
    {
        return $this->update($user, $appointment);
    }

    private function sees(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointments.view_all')) {
            return true;
        }

        return $user->can('appointments.view_own') && (int) $appointment->dentist_id === (int) $user->id;
    }
}
