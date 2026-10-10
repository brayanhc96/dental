<?php

namespace App\Services;

use App\Enums\CashSessionStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\CashSession;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Quote;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PaymentService
{
    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
        private readonly PatientBalance $balances,
    ) {}

    /**
     * @param  array{patient_id: int, amount: string|Money, method: PaymentMethod|string, reference?: ?string, paid_date?: string, paid_time?: string, paid_at?: CarbonImmutable, notes?: ?string, cash_session_id?: ?int}  $data
     * @param  array<int, array{quote_id: int, amount: string|Money}>  $allocations
     */
    public function register(array $data, array $allocations = []): Payment
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can('payments.create')) {
            throw new DomainRuleException('No tienes permiso para registrar cobros.');
        }

        $patient = Patient::query()->findOrFail($data['patient_id']);
        $amount = $this->parseMoney($data['amount']);
        $method = $this->parseMethod($data['method'] ?? null);

        $this->validateAmount($amount);
        $this->validateReference($method, $data['reference'] ?? null);

        $cashSession = $this->resolveCashSession($method, $data['cash_session_id'] ?? null, $user);

        $allocationRows = $this->normalizeAllocations($allocations);
        $this->validateAllocationSum($amount, $allocationRows);

        $paidAt = $this->resolvePaidAt($data);

        $year = (int) ClinicClock::toLocal($paidAt)->year;

        return DB::transaction(function () use ($patient, $amount, $method, $data, $cashSession, $allocationRows, $paidAt, $year, $user): Payment {
            $this->validateAllocationTargets($patient, $allocationRows);
            $number = $this->sequences->internalReceiptNumber($year);

            $payment = Payment::query()->create([
                'patient_id' => $patient->id,
                'number' => $number,
                'cash_session_id' => $cashSession?->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                'paid_at' => $paidAt,
                'status' => PaymentStatus::Valid,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                'received_by' => $user->id,
            ]);

            foreach ($allocationRows as $row) {
                PaymentAllocation::query()->create([
                    'payment_id' => $payment->id,
                    'quote_id' => $row['quote_id'],
                    'sales_document_id' => null,
                    'amount' => $row['amount'],
                    'created_by' => $user->id,
                ]);

                if ($row['quote_id'] !== null) {
                    $quote = Quote::query()->whereKey($row['quote_id'])->lockForUpdate()->firstOrFail();
                    $quote->update([
                        'paid_total' => Money::of($quote->paid_total)->plus($row['amount']),
                    ]);
                }
            }

            $this->audit->log('payments.created', $payment, [], [
                'number' => $number,
                'amount' => (string) $amount,
                'method' => $method->value,
            ]);

            return $payment->fresh(['allocations', 'patient']);
        });
    }

    /**
     * @return Collection<int, array{quote: Quote, amount: Money}>
     */
    public function suggestAllocations(Patient $patient, Money|string $amount): Collection
    {
        $remaining = Money::of($amount);
        $suggestions = collect();

        $quotes = Quote::query()
            ->where('patient_id', $patient->id)
            ->where('status', QuoteStatus::Accepted)
            ->orderBy('accepted_at')
            ->orderBy('id')
            ->get();

        foreach ($quotes as $quote) {
            if ($remaining->isZero() || $remaining->compareTo('0') < 0) {
                break;
            }

            $due = $quote->balanceDue();

            if ($due->isZero() || $due->isNegative()) {
                continue;
            }

            $slice = $remaining->compareTo($due) <= 0 ? $remaining : $due;
            $suggestions->push(['quote' => $quote, 'amount' => $slice]);
            $remaining = $remaining->minus($slice);
        }

        return $suggestions;
    }

    public function allocateCredit(Patient $patient, Quote $quote, Money|string $amount, ?User $user = null): PaymentAllocation
    {
        $user ??= auth()->user();

        if (! $user instanceof User || ! $user->can('payments.create')) {
            throw new DomainRuleException('No tienes permiso para registrar cobros.');
        }

        $slice = Money::of($amount);

        if ($slice->isZero() || $slice->isNegative()) {
            throw new DomainRuleException('Ingresa un monto mayor a S/ 0.00.');
        }

        $credit = $this->balances->credit($patient);

        if ($slice->compareTo($credit) > 0) {
            throw new DomainRuleException('El saldo a favor del paciente es de S/ '.(string) $credit.'.');
        }

        return DB::transaction(function () use ($patient, $quote, $slice, $user): PaymentAllocation {
            $lockedQuote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if (! $lockedQuote->isAccepted() || $lockedQuote->patient_id !== $patient->id) {
                throw new DomainRuleException('El presupuesto no está aceptado o no pertenece al paciente.');
            }

            $due = $lockedQuote->balanceDue();

            if ($slice->compareTo($due) > 0) {
                throw new DomainRuleException('El presupuesto '.$lockedQuote->number.' solo tiene un saldo de S/ '.(string) $due.'.');
            }

            $payment = Payment::query()
                ->with('allocations')
                ->where('patient_id', $patient->id)
                ->where('status', PaymentStatus::Valid)
                ->orderBy('paid_at')
                ->lockForUpdate()
                ->get()
                ->first(fn (Payment $p) => $this->unallocatedOnPayment($p)->compareTo($slice) >= 0);

            if ($payment === null) {
                throw new DomainRuleException('No hay un cobro con saldo a favor suficiente para imputar.');
            }

            $allocation = PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'quote_id' => $lockedQuote->id,
                'amount' => $slice,
                'created_by' => $user->id,
            ]);

            $lockedQuote->update([
                'paid_total' => Money::of($lockedQuote->paid_total)->plus($slice),
            ]);

            $this->audit->log('payments.credit_allocated', $allocation, [], [
                'quote_id' => $lockedQuote->id,
                'amount' => (string) $slice,
            ]);

            return $allocation;
        });
    }

    public function void(Payment $payment, string $reason, ?User $user = null): Payment
    {
        $user ??= auth()->user();

        if (! $user instanceof User || ! $user->can('payments.void')) {
            throw new DomainRuleException('No tienes permiso para anular cobros.');
        }

        if ($payment->allocations()->whereNotNull('sales_document_id')->exists()) {
            $docId = $payment->allocations()->whereNotNull('sales_document_id')->value('sales_document_id');

            throw new DomainRuleException('Primero emite una nota de crédito del comprobante '.$docId.'.');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainRuleException('Indica el motivo de la anulación.');
        }

        return DB::transaction(function () use ($payment, $reason, $user): Payment {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! $payment->isValid()) {
                throw new DomainRuleException('Este cobro ya está anulado.');
            }

            $this->assertMayVoid($payment, $user);

            $payment->load('allocations');

            foreach ($payment->allocations as $allocation) {
                if ($allocation->quote_id !== null) {
                    $quote = Quote::query()->whereKey($allocation->quote_id)->lockForUpdate()->first();
                    if ($quote !== null) {
                        $quote->update([
                            'paid_total' => Money::of($quote->paid_total)->minus($allocation->amount),
                        ]);
                    }
                }

                $allocation->delete();
            }

            $before = ['status' => $payment->status->value, 'amount' => (string) $payment->amount];

            $payment->update([
                'status' => PaymentStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ]);

            $this->audit->log('payments.voided', $payment, $before, [
                'void_reason' => $reason,
            ]);

            return $payment->fresh();
        });
    }

    private function validateAmount(Money $amount): void
    {
        if ($amount->isZero() || $amount->isNegative() || $amount->compareTo('99999.99') > 0) {
            throw new DomainRuleException('Ingresa un monto mayor a S/ 0.00.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePaidAt(array $data): CarbonImmutable
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new DomainRuleException('Debes iniciar sesión.');
        }

        $paidAt = $data['paid_at'] ?? null;

        if ($paidAt instanceof CarbonImmutable) {
            $utc = $paidAt->utc();
            $this->validatePaidAtLocal(ClinicClock::toLocal($utc), $user);

            return $utc;
        }

        $date = (string) ($data['paid_date'] ?? ClinicClock::today()->toDateString());
        $time = (string) ($data['paid_time'] ?? '12:00');
        $utc = ClinicClock::fromLocal($date, $time);
        $this->validatePaidAtLocal(ClinicClock::toLocal($utc), $user);

        return $utc;
    }

    private function validatePaidAtLocal(CarbonImmutable $local, User $user): void
    {
        $today = ClinicClock::today();
        $min = $today->subDays(3);

        if ($local->greaterThan($today->endOfDay())) {
            throw new DomainRuleException('La fecha del cobro no puede ser futura.');
        }

        if ($local->lessThan($min) && ! $user->hasRole(UserRole::Admin->value)) {
            throw new DomainRuleException('Solo puedes registrar cobros de los últimos 3 días.');
        }
    }

    private function validateReference(PaymentMethod $method, ?string $reference): void
    {
        if (! $method->requiresReference()) {
            return;
        }

        $reference = trim((string) $reference);

        if (strlen($reference) < 4 || strlen($reference) > 40) {
            throw new DomainRuleException('Ingresa el número de operación.');
        }
    }

    private function resolveCashSession(PaymentMethod $method, mixed $cashSessionId, User $user): ?CashSession
    {
        if (! $method->requiresOpenCashSession()) {
            return null;
        }

        $session = null;

        if ($cashSessionId !== null) {
            $session = CashSession::query()->whereKey($cashSessionId)->first();
        }

        if ($session === null) {
            throw new DomainRuleException('Abre la caja del día antes de registrar cobros en efectivo.');
        }

        if (! $session->isOpen() || (int) $session->opened_by !== (int) $user->id) {
            throw new DomainRuleException('Abre la caja del día antes de registrar cobros en efectivo.');
        }

        return $session;
    }

    /**
     * @param  array<int, array{quote_id: int|null, amount: string|Money}>  $allocations
     * @return list<array{quote_id: int|null, amount: Money}>
     */
    private function normalizeAllocations(array $allocations): array
    {
        $rows = [];
        $seen = [];

        foreach ($allocations as $row) {
            if (! isset($row['quote_id'])) {
                throw new DomainRuleException('Cada asignación debe ir a un presupuesto.');
            }

            $quoteId = (int) $row['quote_id'];

            if (isset($seen[$quoteId])) {
                throw new DomainRuleException('No repitas el mismo presupuesto en la asignación.');
            }

            $seen[$quoteId] = true;

            $amount = $this->parseMoney($row['amount']);

            if ($amount->isZero()) {
                continue;
            }

            $rows[] = [
                'quote_id' => $quoteId,
                'amount' => $amount,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{quote_id: int|null, amount: Money}>  $allocations
     */
    private function validateAllocationSum(Money $paymentAmount, array $allocations): void
    {
        $sum = Money::zero();

        foreach ($allocations as $row) {
            $sum = $sum->plus($row['amount']);
        }

        if ($sum->compareTo($paymentAmount) > 0) {
            throw new DomainRuleException(
                'Estás asignando S/ '.(string) $sum.' y el cobro es de S/ '.(string) $paymentAmount.'.'
            );
        }

    }

    /**
     * @param  list<array{quote_id: int|null, amount: Money}>  $allocations
     */
    private function validateAllocationTargets(Patient $patient, array $allocations): void
    {
        foreach ($allocations as $row) {
            $quote = Quote::query()->whereKey($row['quote_id'])->lockForUpdate()->first();

            if ($quote === null || $quote->patient_id !== $patient->id || ! $quote->isAccepted()) {
                throw new DomainRuleException('El presupuesto no está aceptado o no pertenece al paciente.');
            }

            $due = $quote->balanceDue();

            if ($row['amount']->compareTo($due) > 0) {
                throw new DomainRuleException(
                    'El presupuesto '.$quote->number.' solo tiene un saldo de S/ '.(string) $due.'.'
                );
            }
        }
    }

    private function assertMayVoid(Payment $payment, User $user): void
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return;
        }

        if (! $user->can('payments.void')) {
            throw new DomainRuleException('No tienes permiso para anular cobros.');
        }

        $paidOn = ClinicClock::toLocal($payment->paid_at)->toDateString();

        if ($paidOn !== ClinicClock::today()->toDateString()) {
            throw new DomainRuleException('Solo puedes anular cobros del día con la caja abierta.');
        }

        $hasOpenCash = CashSession::query()
            ->where('opened_by', $user->id)
            ->where('status', CashSessionStatus::Open)
            ->where('opened_at', '>=', ClinicClock::today()->startOfDay()->utc())
            ->exists();

        if (! $hasOpenCash) {
            throw new DomainRuleException('Abre la caja del día para anular este cobro.');
        }
    }

    private function parseMoney(mixed $value): Money
    {
        try {
            return Money::of($value);
        } catch (\Throwable) {
            throw new DomainRuleException('Ingresa un monto válido.');
        }
    }

    private function parseMethod(mixed $method): PaymentMethod
    {
        try {
            return $method instanceof PaymentMethod
                ? $method
                : PaymentMethod::from((string) $method);
        } catch (\Throwable) {
            throw new DomainRuleException('Elige un medio de pago válido.');
        }
    }

    private function unallocatedOnPayment(Payment $payment): Money
    {
        $allocated = $payment->allocations->reduce(
            fn (Money $carry, PaymentAllocation $row) => $carry->plus($row->amount),
            Money::zero()
        );

        return Money::of($payment->amount)->minus($allocated);
    }
}
