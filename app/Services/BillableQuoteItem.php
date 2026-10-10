<?php

namespace App\Services;

use App\Models\Quote;
use App\Models\QuoteItem;
use App\Support\Money;

/** Ítem de presupuesto aprobado (`quotes.status = accepted`) con saldo pendiente. */
final class BillableQuoteItem
{
    public function __construct(
        public readonly QuoteItem $item,
        public readonly Quote $quote,
        public readonly Money $balance,
    ) {}
}
