<?php

namespace App\Services;

use App\Enums\QuoteStatus;
use App\Exceptions\DomainRuleException;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Service;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\Money;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QuoteService
{
    public function __construct(
        private readonly PriceResolver $prices,
        private readonly SequenceService $sequences,
        private readonly FindingServiceRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    public function openDraft(Patient $patient): Quote
    {
        Gate::authorize('create', Quote::class);

        $existing = Quote::query()
            ->where('patient_id', $patient->id)
            ->where('status', QuoteStatus::Draft)
            ->first();

        if ($existing !== null) {
            return $existing->load('items');
        }

        return DB::transaction(function () use ($patient): Quote {
            $year = ClinicClock::now()->year;
            $n = $this->sequences->next('quote_'.$year, (int) $patient->clinic_id);
            $chart = $patient->activeOdontogram();
            $actor = auth()->user();

            $quote = Quote::query()->create([
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'odontogram_id' => $chart?->id,
                'number' => $this->sequences->yearly('PR', $year, $n),
                'version' => 1,
                'status' => QuoteStatus::Draft,
                'total' => '0.00',
                'discount_total' => '0.00',
                'paid_total' => '0.00',
                'created_by' => $actor instanceof User ? $actor->id : null,
            ]);

            $this->writeFindingLines($quote);

            return $this->recalculate($quote->fresh(), Money::zero());
        });
    }

    public function syncFindings(Quote $quote): Quote
    {
        Gate::authorize('update', $quote);
        $this->guardDraft($quote);

        return DB::transaction(function () use ($quote): Quote {
            $quote->items()->whereNotNull('odontogram_finding_id')->delete();
            $chart = $quote->patient->activeOdontogram();
            $quote->forceFill(['odontogram_id' => $chart?->id])->save();
            $this->writeFindingLines($quote->fresh());
            $fresh = $quote->fresh();
            $discount = Money::of($quote->discount_total);
            $subtotal = $this->subtotal($fresh);

            if ($discount->compareTo($subtotal) > 0) {
                $discount = $subtotal;
            }

            return $this->recalculate($fresh, $discount);
        });
    }

    public function addManualItem(Quote $quote, Service $service, int $quantity = 1, ?int $tooth = null, ?int $findingId = null): QuoteItem
    {
        Gate::authorize('update', $quote);
        $this->guardDraft($quote);

        if ($quantity < 1 || $quantity > 99) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe estar entre 1 y 99.']);
        }

        if ($tooth !== null && ($tooth < 11 || $tooth > 85)) {
            throw ValidationException::withMessages(['tooth' => 'Pieza FDI inválida.']);
        }

        if (! $service->is_active) {
            throw ValidationException::withMessages(['service_id' => 'Ese servicio no está activo.']);
        }

        $price = $this->prices->for($service);

        if ($price === null) {
            throw ValidationException::withMessages([
                'service_id' => 'Falta definir el precio de '.$service->name.'.',
            ]);
        }

        $finding = null;

        if ($findingId !== null) {
            $finding = $this->findingForPatient($quote->patient, $findingId);
            $already = $quote->items()->where('odontogram_finding_id', $finding->id)->exists();

            if ($already) {
                throw new DomainRuleException('Ese hallazgo ya está en el presupuesto.', 'finding');
            }
        }

        return DB::transaction(function () use ($quote, $service, $quantity, $tooth, $price, $finding): QuoteItem {
            $sort = (int) $quote->items()->reorder()->max('sort_order') + 1;
            $line = $price->multipliedBy((string) $quantity);

            $item = $quote->items()->create([
                'clinic_id' => $quote->clinic_id,
                'odontogram_finding_id' => $finding?->id,
                'service_id' => $service->id,
                'description' => $this->describe($service, $tooth ?? $finding?->tooth),
                'tooth' => $tooth ?? $finding?->tooth,
                'quantity' => $quantity,
                'unit_price' => (string) $price,
                'discount_amount' => '0.00',
                'line_total' => (string) $line,
                'sort_order' => $sort,
            ]);

            $this->recalculate($quote->fresh(), Money::of($quote->discount_total));

            return $item->fresh();
        });
    }

    public function removeItem(Quote $quote, QuoteItem $item): void
    {
        Gate::authorize('update', $quote);
        $this->guardDraft($quote);

        if ($item->quote_id !== $quote->id) {
            throw new DomainRuleException('Esa línea no pertenece a este presupuesto.', 'item');
        }

        DB::transaction(function () use ($quote, $item): void {
            $item->delete();
            $fresh = $quote->fresh();
            $discount = Money::of($fresh->discount_total);
            $subtotal = $this->subtotal($fresh);

            if ($discount->compareTo($subtotal) > 0) {
                $discount = $subtotal;
            }

            $this->recalculate($fresh, $discount);
        });
    }

    public function setDiscount(Quote $quote, Money $discount): Quote
    {
        Gate::authorize('update', $quote);
        $this->guardDraft($quote);

        if ($discount->isNegative()) {
            throw new DomainRuleException('El descuento no puede ser negativo.', 'discount');
        }

        return DB::transaction(fn (): Quote => $this->recalculate($quote->fresh(), $discount));
    }

    public function send(Quote $quote): Quote
    {
        Gate::authorize('send', $quote);
        $this->guardDraft($quote);

        if ($quote->items()->doesntExist()) {
            throw new DomainRuleException('El presupuesto no tiene ítems.', 'status');
        }

        $now = ClinicClock::now()->utc();

        $quote->forceFill([
            'status' => QuoteStatus::Sent,
            'sent_at' => $now,
            'expires_at' => $now->addDays(PlanQuoteService::VALIDITY_DAYS),
        ])->save();

        $this->audit->log('quotes.sent', $quote, [], [
            'number' => $quote->number,
            'status' => QuoteStatus::Sent->value,
        ]);

        return $quote->fresh();
    }

    public function createVersion(Quote $quote): Quote
    {
        Gate::authorize('version', $quote);

        if ($quote->isDraft()) {
            throw new DomainRuleException('El borrador ya es la versión editable.', 'status');
        }

        return DB::transaction(function () use ($quote): Quote {
            // Bloquea todas las versiones del número: evita dos borradores por doble clic
            // y ramas paralelas (versionar una versión vieja mientras otra sigue viva).
            $siblings = Quote::query()
                ->where('clinic_id', $quote->clinic_id)
                ->where('number', $quote->number)
                ->orderByDesc('version')
                ->lockForUpdate()
                ->get();

            $existingDraft = $siblings->first(fn (Quote $row): bool => $row->isDraft());

            if ($existingDraft !== null) {
                return $existingDraft->load('items');
            }

            $source = $siblings->first();

            if ($source === null || $source->id !== $quote->id) {
                throw new DomainRuleException('Solo se crea una versión desde la última versión del presupuesto.', 'status');
            }

            Gate::authorize('version', $source);

            if ($source->status === QuoteStatus::Sent) {
                $source->forceFill([
                    'status' => QuoteStatus::Cancelled,
                    'decision_reason' => 'Nueva versión',
                ])->save();
            }

            $nextVersion = $source->version + 1;

            $copy = Quote::query()->create([
                'clinic_id' => $source->clinic_id,
                'patient_id' => $source->patient_id,
                'odontogram_id' => $source->odontogram_id,
                'plan_id' => $source->plan_id,
                'number' => $source->number,
                'version' => $nextVersion,
                'parent_quote_id' => $source->id,
                'status' => QuoteStatus::Draft,
                'total' => '0.00',
                'discount_total' => '0.00',
                'paid_total' => '0.00',
                'created_by' => auth()->id(),
            ]);

            foreach ($source->items()->orderBy('sort_order')->orderBy('id')->get() as $item) {
                $copy->items()->create([
                    'clinic_id' => $copy->clinic_id,
                    'odontogram_finding_id' => $item->odontogram_finding_id,
                    'plan_item_id' => $item->plan_item_id,
                    'service_id' => $item->service_id,
                    'description' => $item->description,
                    'tooth' => $item->tooth,
                    'quantity' => $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'discount_amount' => (string) $item->discount_amount,
                    'line_total' => (string) $item->line_total,
                    'sort_order' => $item->sort_order,
                ]);
            }

            return $this->recalculate($copy->fresh(), Money::of($source->discount_total));
        });
    }

    public function accept(Quote $quote): Quote
    {
        Gate::authorize('accept', $quote);
        $this->guardAcceptable($quote);

        $quote->forceFill([
            'status' => QuoteStatus::Accepted,
            'accepted_at' => ClinicClock::now()->utc(),
            'accepted_via' => 'staff',
        ])->save();

        $this->audit->log('quotes.accepted', $quote, [], [
            'number' => $quote->number,
            'status' => QuoteStatus::Accepted->value,
        ]);

        return $quote->fresh();
    }

    public function acceptInClinic(Quote $quote, string $signerName): Quote
    {
        Gate::authorize('accept', $quote);
        $this->guardAcceptable($quote);

        $name = trim($signerName);

        if (mb_strlen($name) < 3) {
            throw ValidationException::withMessages([
                'signer_name' => 'Escribe el nombre de quien firma (mínimo 3 caracteres).',
            ]);
        }

        return DB::transaction(function () use ($quote, $name): Quote {
            $now = ClinicClock::now()->utc();
            $quote->forceFill([
                'status' => QuoteStatus::Accepted,
                'accepted_at' => $now,
                'accepted_via' => 'in_clinic',
            ])->save();

            $quote->signatures()->create([
                'clinic_id' => $quote->clinic_id,
                'kind' => 'full_acceptance',
                'signer_name' => mb_substr($name, 0, 200),
                'relationship' => 'patient',
                'method' => 'click_accept',
                'document_hash' => $quote->documentHash(),
                'signed_at' => $now,
            ]);

            $this->audit->log('quotes.accepted', $quote, [], [
                'number' => $quote->number,
                'status' => QuoteStatus::Accepted->value,
                'via' => 'in_clinic',
            ]);

            return $quote->fresh('signatures');
        });
    }

    public function reject(Quote $quote): Quote
    {
        Gate::authorize('accept', $quote);

        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
            throw new DomainRuleException('Solo se rechaza un presupuesto en borrador o enviado.', 'status');
        }

        $quote->forceFill([
            'status' => QuoteStatus::Rejected,
            'accepted_at' => null,
            'accepted_via' => null,
        ])->save();

        $this->audit->log('quotes.rejected', $quote, [], [
            'number' => $quote->number,
            'status' => QuoteStatus::Rejected->value,
        ]);

        return $quote->fresh();
    }

    /**
     * Ítems de presupuestos aprobados (status `accepted`) que todavía tienen saldo.
     * `quotes.paid_total` se descuenta en orden de línea. Caja (feat/cashier) cobra desde aquí.
     *
     * @return Collection<int, BillableQuoteItem>
     */
    public function billableItems(Patient $patient): Collection
    {
        $quotes = Quote::query()
            ->where('patient_id', $patient->id)
            ->where('status', QuoteStatus::Accepted)
            ->with(['items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->orderBy('id')
            ->get();

        $billable = collect();

        foreach ($quotes as $quote) {
            $paidLeft = Money::of($quote->paid_total);

            foreach ($quote->items as $item) {
                $line = Money::of($item->line_total);

                if ($paidLeft->compareTo($line) >= 0) {
                    $paidLeft = $paidLeft->minus($line);

                    continue;
                }

                $balance = $line->minus($paidLeft);
                $paidLeft = Money::zero();

                if ($balance->compareTo('0') > 0) {
                    $billable->push(new BillableQuoteItem($item, $quote, $balance));
                }
            }
        }

        return $billable;
    }

    /**
     * Hallazgos vigentes que no tienen línea en el borrador.
     *
     * @return Collection<int, array{finding: OdontogramFinding, service: Service|null, manual: bool, missing_price: bool}>
     */
    public function lineGaps(Patient $patient): Collection
    {
        $chart = $patient->activeOdontogram();

        if ($chart === null) {
            return collect();
        }

        $linked = QuoteItem::query()
            ->whereNotNull('odontogram_finding_id')
            ->whereHas('quote', fn ($query) => $query
                ->where('patient_id', $patient->id)
                ->where('status', QuoteStatus::Draft))
            ->pluck('odontogram_finding_id');

        return $chart->findings()
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->with('catalog')
            ->get()
            ->reject(fn (OdontogramFinding $finding) => $linked->contains($finding->id))
            ->map(function (OdontogramFinding $finding): array {
                $code = $this->rules->serviceCode($finding);
                $service = $code === null
                    ? null
                    : Service::query()->where('code', $code)->where('is_active', true)->first();
                $price = $service === null ? null : $this->prices->for($service);

                return [
                    'finding' => $finding,
                    'service' => $service,
                    'manual' => $code === null || $service === null,
                    'missing_price' => $service !== null && $price === null,
                ];
            })
            ->filter(fn (array $gap): bool => $gap['manual'] || $gap['missing_price'])
            ->values();
    }

    private function writeFindingLines(Quote $quote): void
    {
        $chart = $quote->patient->activeOdontogram();

        if ($chart === null) {
            return;
        }

        $sort = (int) $quote->items()->reorder()->max('sort_order');

        $findings = $chart->findings()
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->get();

        foreach ($findings as $finding) {
            $code = $this->rules->serviceCode($finding);

            if ($code === null) {
                continue;
            }

            $service = Service::query()->where('code', $code)->where('is_active', true)->first();

            if ($service === null) {
                continue;
            }

            $price = $this->prices->for($service);

            if ($price === null) {
                continue;
            }

            $sort++;
            $quote->items()->create([
                'clinic_id' => $quote->clinic_id,
                'odontogram_finding_id' => $finding->id,
                'service_id' => $service->id,
                'description' => $this->describe($service, $finding->tooth),
                'tooth' => $finding->tooth,
                'quantity' => 1,
                'unit_price' => (string) $price,
                'discount_amount' => '0.00',
                'line_total' => (string) $price,
                'sort_order' => $sort,
            ]);
        }
    }

    private function recalculate(Quote $quote, Money $discount): Quote
    {
        $items = $quote->items()->orderBy('sort_order')->orderBy('id')->get();
        $subtotals = $items->map(fn (QuoteItem $item): Money => $item->lineSubtotal())->values();
        $subtotal = $subtotals->reduce(fn (Money $carry, Money $line): Money => $carry->plus($line), Money::zero());

        if ($discount->compareTo($subtotal) > 0) {
            throw new DomainRuleException('El descuento no puede superar el subtotal.', 'discount');
        }

        $shares = [];
        $allocated = Money::zero();
        $largestIndex = 0;
        $largest = Money::zero();

        foreach ($subtotals as $index => $line) {
            if ($line->compareTo($largest) > 0) {
                $largest = $line;
                $largestIndex = $index;
            }

            if ($subtotal->isZero() || $discount->isZero()) {
                $shares[$index] = Money::zero();

                continue;
            }

            $share = Money::of(
                $line->amount->multipliedBy($discount->amount)->dividedBy($subtotal->amount, 2, RoundingMode::HalfUp),
            );
            $shares[$index] = $share;
            $allocated = $allocated->plus($share);
        }

        if ($shares !== []) {
            $diff = $discount->minus($allocated);

            if (! $diff->isZero()) {
                $adjusted = $shares[$largestIndex]->plus($diff);

                if ($adjusted->isNegative() || $adjusted->compareTo($subtotals[$largestIndex]) > 0) {
                    throw new DomainRuleException('No se pudo prorratear el descuento.', 'discount');
                }

                $shares[$largestIndex] = $adjusted;
            }
        }

        $total = Money::zero();

        foreach ($items->values() as $index => $item) {
            $share = $shares[$index] ?? Money::zero();
            $lineTotal = $subtotals[$index]->minus($share);
            $item->forceFill([
                'discount_amount' => (string) $share,
                'line_total' => (string) $lineTotal,
            ])->save();
            $total = $total->plus($lineTotal);
        }

        $quote->forceFill([
            'discount_total' => (string) $discount,
            'total' => (string) $total,
        ])->save();

        return $quote->fresh('items');
    }

    private function subtotal(Quote $quote): Money
    {
        return $quote->items->reduce(
            fn (Money $carry, QuoteItem $item): Money => $carry->plus($item->lineSubtotal()),
            Money::zero(),
        );
    }

    private function guardDraft(Quote $quote): void
    {
        if (! $quote->isDraft()) {
            throw new DomainRuleException('Solo se edita un presupuesto en borrador.', 'status');
        }
    }

    private function guardAcceptable(Quote $quote): void
    {
        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
            throw new DomainRuleException('Solo se aprueba un presupuesto en borrador o enviado.', 'status');
        }

        if ($quote->status === QuoteStatus::Sent && $quote->expires_at !== null && ! $quote->expires_at->isFuture()) {
            throw new DomainRuleException('El presupuesto caducó. Crea una nueva versión.', 'status');
        }

        if ($quote->items()->doesntExist()) {
            throw new DomainRuleException('El presupuesto no tiene ítems.', 'status');
        }
    }

    private function findingForPatient(Patient $patient, int $findingId): OdontogramFinding
    {
        $chart = $patient->activeOdontogram();
        $finding = $chart?->findings()
            ->whereKey($findingId)
            ->whereNull('voided_at')
            ->whereNull('resolved_at')
            ->first();

        if ($finding === null) {
            throw ValidationException::withMessages(['finding' => 'Ese hallazgo no está en el odontograma vigente.']);
        }

        return $finding;
    }

    private function describe(Service $service, ?int $tooth): string
    {
        $label = $service->name;

        if ($tooth !== null) {
            $label .= ' · pieza '.$tooth;
        }

        return mb_substr($label, 0, 200);
    }
}
