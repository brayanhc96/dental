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

    /** Los presupuestos de un plan van por PlanQuoteService (activa el plan al aceptar). */
    public function send(User $user, Quote $quote): bool
    {
        return $user->can('quotes.send') && $quote->plan_id === null && $quote->status === QuoteStatus::Draft;
    }

    public function accept(User $user, Quote $quote): bool
    {
        return $user->can('quotes.accept')
            && $quote->plan_id === null
            && in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true);
    }

    /** Aprobado no se versiona (ya puede tener cobros); cancelado = versión ya reemplazada. */
    public function version(User $user, Quote $quote): bool
    {
        return $user->can('quotes.manage')
            && $quote->plan_id === null
            && in_array($quote->status, [QuoteStatus::Sent, QuoteStatus::Rejected, QuoteStatus::Expired], true);
    }
}
