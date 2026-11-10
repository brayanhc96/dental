<?php

namespace App\Policies;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return $user->can('clinical.view');
    }

    public function create(User $user): bool
    {
        return $user->can('quotes.manage');
    }

    public function update(User $user, Quote $quote): bool
    {
        return $user->can('quotes.manage') && $quote->status === QuoteStatus::Draft;
    }

    public function send(User $user, Quote $quote): bool
    {
        return $user->can('quotes.send') && $quote->status === QuoteStatus::Draft;
    }

    public function accept(User $user, Quote $quote): bool
    {
        return $user->can('quotes.accept') && in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true);
    }

    public function version(User $user, Quote $quote): bool
    {
        return $user->can('quotes.manage') && $quote->status !== QuoteStatus::Draft;
    }
}
