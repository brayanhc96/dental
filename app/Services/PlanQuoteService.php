<?php

namespace App\Services;

use App\Enums\QuoteStatus;
use App\Enums\TreatmentItemStatus;
use App\Enums\TreatmentPlanStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Presupuestos: borrador ÔåÆ enviado ÔåÆ aceptado / rechazado / caducado / cancelado.
 * Montos en PEN con 2 decimales (Money). Todas las transiciones van con lockForUpdate.
 */
final class PlanQuoteService
{
    public const VALIDITY_DAYS = 30;

    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /** Crea un presupuesto en borrador a partir de los ├¡tems actuales del plan (versi├│n siguiente si ya hubo). */
    public function createFromPlan(TreatmentPlan $plan): Quote
    {
        $previous = Quote::query()->where('plan_id', $plan->id)->orderByDesc('version')->first();
        $year = (int) ClinicClock::now()->year;
        // Versiones del mismo plan comparten n├║mero; la primera versi├│n pide n├║mero nuevo.
        $number = $previous === null
            ? $this->sequences->yearly('PR', $year, $this->sequences->next('quote_'.$year, (int) $plan->clinic_id), 4)
            : $previous->number;
        $version = $previous === null ? 1 : $previous->version + 1;
        $quote = Quote::query()->create([
            'clinic_id' => $plan->clinic_id,
            'patient_id' => $plan->patient_id,
            'plan_id' => $plan->id,
            'number' => $number,
            'version' => $version,
            'parent_quote_id' => $previous?->id,
            'status' => QuoteStatus::Draft,
            'total' => '0.00',
            'discount_total' => '0.00',
            'paid_total' => '0.00',
        ]);

        $this->copyItems($quote, $plan);

        return $quote->refresh();
    }

    /** Rehace las l├¡neas y totales de un borrador a partir del plan (tras editar ├¡tems). */
    public function syncDraft(Quote $quote, TreatmentPlan $plan): void
    {
        if ($quote->status !== QuoteStatus::Draft) {
            throw new DomainRuleException('Solo se puede actualizar un presupuesto en borrador.');
        }

        QuoteItem::query()->where('quote_id', $quote->id)->delete();
        $this->copyItems($quote, $plan);
    }

    public function send(Quote $quote, User $actor): Quote
    {
        $this->authorize($actor, 'quotes.send');

        return DB::transaction(function () use ($quote, $actor): Quote {
            $quote = $this->lock($quote);
            $this->expireIfDue($quote, $actor, save: false);

            if ($quote->status !== QuoteStatus::Draft) {
                throw new DomainRuleException('Solo puedes enviar un presupuesto en borrador.');
            }

            if ($quote->items()->count() === 0 || Money::of($quote->total)->isZero()) {
                throw new DomainRuleException('El presupuesto no tiene importe para enviar.');
            }

            $now = ClinicClock::now()->utc();
            $before = ['status' => $quote->status->value];

            $quote->update([
                'status' => QuoteStatus::Sent,
                'sent_at' => $now,
                'expires_at' => $now->addDays(self::VALIDITY_DAYS),
            ]);

            $this->audit->log('quote.sent', $quote, $before, ['status' => QuoteStatus::Sent->value, 'expires_at' => (string) $quote->expires_at]);

            return $quote->refresh();
        });
    }

    public function accept(Quote $quote, User $actor): Quote
    {
        $this->authorize($actor, 'quotes.accept');

        return DB::transaction(function () use ($quote, $actor): Quote {
            $quote = $this->lock($quote);

            // Si venci├│ se marca caducado y se devuelve sin aceptar: no lanzamos excepci├│n dentro de la
            // transacci├│n porque revertir├¡a la caducidad. El llamador ve el estado Caducado.
            if ($this->expireIfDue($quote, $actor, save: true)) {
                return $quote->refresh();
            }

            if ($quote->status !== QuoteStatus::Sent) {
                throw new DomainRuleException('Solo puedes aceptar un presupuesto enviado.');
            }

            $before = ['status' => $quote->status->value];
            $quote->update([
                'status' => QuoteStatus::Accepted,
                'accepted_at' => ClinicClock::now()->utc(),
                'accepted_via' => 'staff',
            ]);

            $plan = TreatmentPlan::query()->whereKey($quote->plan_id)->lockForUpdate()->firstOrFail();
            $plan->update(['status' => TreatmentPlanStatus::Active]);
            TreatmentPlanItem::query()->where('plan_id', $plan->id)->update(['status' => TreatmentItemStatus::Accepted->value]);

            $this->audit->log('quote.accepted', $quote, $before, ['status' => QuoteStatus::Accepted->value]);
            $this->audit->log('plan.activated', $plan, ['status' => TreatmentPlanStatus::Pending->value], ['status' => TreatmentPlanStatus::Active->value]);

            return $quote->refresh();
        });
    }

    public function reject(Quote $quote, string $reason, User $actor): Quote
    {
        $this->authorize($actor, 'quotes.accept');
        $reason = $this->reason($reason, 'el motivo del rechazo');

        return DB::transaction(function () use ($quote, $reason): Quote {
            $quote = $this->lock($quote);

            if ($quote->status !== QuoteStatus::Sent) {
                throw new DomainRuleException('Solo puedes rechazar un presupuesto enviado.');
            }

            $before = ['status' => $quote->status->value];
            $quote->update(['status' => QuoteStatus::Rejected, 'decision_reason' => $reason]);
            $this->returnPlanToDraft($quote);

            $this->audit->log('quote.rejected', $quote, $before, ['status' => QuoteStatus::Rejected->value, 'reason' => $reason]);

            return $quote->refresh();
        });
    }

    public function cancel(Quote $quote, string $reason, User $actor): Quote
    {
        $this->authorize($actor, 'quotes.manage');
        $reason = $this->reason($reason, 'el motivo de la cancelaci├│n');

        return DB::transaction(function () use ($quote, $reason): Quote {
            $quote = $this->lock($quote);

            if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
                throw new DomainRuleException('Solo se cancela un presupuesto en borrador o enviado.');
            }

            $before = ['status' => $quote->status->value];
            $quote->update(['status' => QuoteStatus::Cancelled, 'decision_reason' => $reason]);
            $this->returnPlanToDraft($quote);

            $this->audit->log('quote.cancelled', $quote, $before, ['status' => QuoteStatus::Cancelled->value, 'reason' => $reason]);

            return $quote->refresh();
        });
    }

    /** Marca caducado si venci├│. Devuelve true si lo marc├│. */
    public function expireIfDue(Quote $quote, ?User $actor = null, bool $save = true): bool
    {
        if ($quote->status !== QuoteStatus::Sent || $quote->expires_at === null || $quote->expires_at->isFuture()) {
            return false;
        }

        if ($save) {
            $before = ['status' => $quote->status->value];
            $quote->update(['status' => QuoteStatus::Expired]);
            $this->returnPlanToDraft($quote);
            $this->audit->log('quote.expired', $quote, $before, ['status' => QuoteStatus::Expired->value]);
        } else {
            $quote->status = QuoteStatus::Expired;
        }

        return true;
    }

    private function copyItems(Quote $quote, TreatmentPlan $plan): void
    {
        $total = Money::zero();
        $discounts = Money::zero();

        foreach ($plan->items()->get() as $line) {
            $gross = $this->gross($line);
            $discount = Money::of($line->discount);
            $subtotal = $gross->minus($discount);

            // Esquema de quote_items compartido con F1-18 (odontograma): cantidad entera, discount_amount, line_total, service_id.
            QuoteItem::query()->create([
                'clinic_id' => $quote->clinic_id,
                'quote_id' => $quote->id,
                'plan_item_id' => $line->id,
                'service_id' => $line->service_id,
                'description' => $line->description,
                'tooth' => ctype_digit((string) $line->tooth_fdi) && (int) $line->tooth_fdi >= 11 && (int) $line->tooth_fdi <= 85 ? (int) $line->tooth_fdi : null,
                'quantity' => (int) $line->quantity,
                'unit_price' => $line->unit_price,
                'discount_amount' => $discount,
                'line_total' => $subtotal,
                'sort_order' => $line->sort_order,
            ]);

            $total = $total->plus($subtotal);
            $discounts = $discounts->plus($discount);
        }

        $quote->update([
            'total' => $total,
            'discount_total' => $discounts,
        ]);
    }

    /** Cantidad ├ù precio unitario, redondeado a 2 decimales (HALF_UP). */
    public function gross(TreatmentPlanItem $line): Money
    {
        return Money::of($line->unit_price)->multipliedBy((string) $line->quantity);
    }

    private function returnPlanToDraft(Quote $quote): void
    {
        $plan = TreatmentPlan::query()->whereKey($quote->plan_id)->lockForUpdate()->first();

        if ($plan !== null && $plan->status === TreatmentPlanStatus::Pending) {
            $plan->update(['status' => TreatmentPlanStatus::Draft]);
            $this->audit->log('plan.returned_to_draft', $plan, ['status' => 'pending'], ['status' => 'draft', 'quote_id' => $quote->id]);
        }
    }

    private function lock(Quote $quote): Quote
    {
        return Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
    }

    private function reason(string $value, string $label): string
    {
        $value = trim($value);

        if (mb_strlen($value) < 3) {
            throw new DomainRuleException('Indica '.$label.'.');
        }

        return mb_substr($value, 0, 255);
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new DomainRuleException('No tienes permiso para esta acci├│n de presupuesto.');
        }
    }
}
