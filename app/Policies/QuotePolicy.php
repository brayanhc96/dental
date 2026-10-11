<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return $user->can('quotes.view');
    }

    public function send(User $user, Quote $quote): bool
    {
        return $user->can('quotes.send');
    }

    public function decide(User $user, Quote $quote): bool
    {
        return $user->can('quotes.accept');
    }

    public function cancel(User $user, Quote $quote): bool
    {
        return $user->can('quotes.manage');
    }
}
