<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Quote;
use App\Support\Money;

final class PatientBalance
{
    public function owed(Patient $patient): Money
    {
        $acceptedTotal = Quote::query()
            ->where('patient_id', $patient->id)
            ->where('status', QuoteStatus::Accepted)
            ->get()
            ->reduce(fn (Money $carry, Quote $quote) => $carry->plus($quote->total), Money::zero());

        $allocatedToQuotes = PaymentAllocation::query()
            ->whereNotNull('quote_id')
            ->whereIn('quote_id', Quote::query()
                ->where('patient_id', $patient->id)
                ->where('status', QuoteStatus::Accepted)
                ->select('id'))
            ->get()
            ->reduce(fn (Money $carry, PaymentAllocation $row) => $carry->plus($row->amount), Money::zero());

        return $acceptedTotal->minus($allocatedToQuotes);
    }

    public function credit(Patient $patient): Money
    {
        $paid = Payment::query()
            ->where('patient_id', $patient->id)
            ->where('status', PaymentStatus::Valid)
            ->get()
            ->reduce(fn (Money $carry, Payment $payment) => $carry->plus($payment->amount), Money::zero());

        $allocated = PaymentAllocation::query()
            ->whereIn('payment_id', Payment::query()
                ->where('patient_id', $patient->id)
                ->where('status', PaymentStatus::Valid)
                ->select('id'))
            ->get()
            ->reduce(fn (Money $carry, PaymentAllocation $row) => $carry->plus($row->amount), Money::zero());

        return $paid->minus($allocated);
    }
}
