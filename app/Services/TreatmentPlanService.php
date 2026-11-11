<?php

namespace App\Services;

use App\Enums\QuoteStatus;
use App\Enums\TreatmentItemStatus;
use App\Enums\TreatmentPlanStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Plan de tratamiento: ítems manuales desde el catálogo (precio de la lista Normal vía PriceResolver).
 * Borrador → Pendiente (al confirmar, con presupuesto en borrador) → Activo (presupuesto aceptado)
 * → Completado (todos los ítems hechos) o Cerrado (con motivo).
 * No hay sugerencias desde el odontograma (Prompt 6E, fuera de esta oleada).
 */
final class TreatmentPlanService
{
    public function __construct(
        private readonly PriceResolver $prices,
        private readonly AuditLogger $audit,
        private readonly PlanQuoteService $quotes,
    ) {}

    public function create(Patient $patient, string $title, User $actor): TreatmentPlan
    {
        $this->authorize($actor, 'plans.manage');
        $title = trim($title);

        if (mb_strlen($title) < 3) {
            throw new DomainRuleException('El nombre del plan necesita al menos 3 caracteres.');
        }

        return DB::transaction(function () use ($patient, $title, $actor): TreatmentPlan {
            $plan = TreatmentPlan::query()->create([
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'title' => mb_substr($title, 0, 120),
                'status' => TreatmentPlanStatus::Draft,
                'created_by' => $actor->id,
            ]);

            $this->audit->log('plan.created', $plan, [], ['title' => $plan->title, 'patient_id' => $patient->id]);

            return $plan;
        });
    }

    public function addItem(TreatmentPlan $plan, Service $service, string $quantity, string $discount, ?string $tooth, User $actor): TreatmentPlanItem
    {
        $this->authorize($actor, 'plans.manage');

        return DB::transaction(function () use ($plan, $service, $quantity, $discount, $tooth): TreatmentPlanItem {
            $plan = $this->lock($plan);
            $this->assertEditable($plan);

            if (! $service->is_active || $service->trashed()) {
                throw new DomainRuleException('Ese servicio está desactivado.');
            }

            $price = $this->prices->for($service);

            if ($price === null) {
                throw new DomainRuleException('Este servicio no tiene precio en la lista Normal. Ponle precio en Configuración → Servicios.');
            }

            $qty = $this->quantity($quantity);
            $disc = $this->money($discount, 'descuento');

            if ($disc->compareTo($price->multipliedBy((string) $qty)) > 0) {
                throw new DomainRuleException('El descuento no puede superar el importe del ítem.');
            }

            $item = TreatmentPlanItem::query()->create([
                'clinic_id' => $plan->clinic_id,
                'plan_id' => $plan->id,
                'service_id' => $service->id,
                'description' => $service->name,
                'tooth_fdi' => $this->tooth($tooth),
                'quantity' => $qty,
                'unit_price' => $price,
                'discount' => $disc,
                'status' => TreatmentItemStatus::Pending,
                'sort_order' => (int) TreatmentPlanItem::query()->where('plan_id', $plan->id)->max('sort_order') + 1,
            ]);

            $this->refreshDraftQuote($plan);
            $this->audit->log('plan.item_added', $plan, [], ['item_id' => $item->id, 'service' => $service->code, 'quantity' => (string) $qty]);

            return $item;
        });
    }

    public function removeItem(TreatmentPlanItem $item, User $actor): void
    {
        $this->authorize($actor, 'plans.manage');

        DB::transaction(function () use ($item): void {
            $plan = $this->lock(TreatmentPlan::query()->whereKey($item->plan_id)->firstOrFail());
            $this->assertEditable($plan);

            $itemId = $item->id;
            $item->delete();
            $this->refreshDraftQuote($plan);
            $this->audit->log('plan.item_removed', $plan, ['item_id' => $itemId], []);
        });
    }

    /** Confirma el plan: pasa a Pendiente y genera el presupuesto en borrador. */
    public function confirm(TreatmentPlan $plan, User $actor): Quote
    {
        $this->authorize($actor, 'plans.manage');

        return DB::transaction(function () use ($plan): Quote {
            $plan = $this->lock($plan);

            if ($plan->status !== TreatmentPlanStatus::Draft) {
                throw new DomainRuleException('Solo puedes confirmar un plan en borrador.');
            }

            if ($plan->items()->count() === 0) {
                throw new DomainRuleException('Agrega al menos un ítem antes de confirmar el plan.');
            }

            $quote = $this->quotes->createFromPlan($plan);
            $plan->update(['status' => TreatmentPlanStatus::Pending]);

            $this->audit->log('plan.confirmed', $plan, ['status' => 'draft'], ['status' => 'pending', 'quote_id' => $quote->id, 'version' => $quote->version]);

            return $quote;
        });
    }

    /** Un ítem pasa a aceptado/hecho. Si todos los ítems están hechos, el plan se completa. */
    public function setItemStatus(TreatmentPlanItem $item, TreatmentItemStatus $status, User $actor): void
    {
        $this->authorize($actor, 'plans.manage');

        DB::transaction(function () use ($item, $status, $actor): void {
            $plan = $this->lock(TreatmentPlan::query()->whereKey($item->plan_id)->firstOrFail());

            if ($plan->status !== TreatmentPlanStatus::Active && $plan->status !== TreatmentPlanStatus::Completed) {
                throw new DomainRuleException('Solo puedes marcar ítems de un plan activo.');
            }

            $item = TreatmentPlanItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $before = $item->status->value;
            $item->update(['status' => $status]);

            $allDone = TreatmentPlanItem::query()->where('plan_id', $plan->id)
                ->where('status', '!=', TreatmentItemStatus::Done->value)->doesntExist();

            if ($allDone && $plan->status === TreatmentPlanStatus::Active) {
                $plan->update(['status' => TreatmentPlanStatus::Completed]);
                $this->audit->log('plan.completed', $plan, ['status' => 'active'], ['status' => 'completed']);
            }

            $this->audit->log('plan.item_status', $item, ['status' => $before], ['status' => $status->value]);

            // Insumos del servicio: se descuentan al pasar a hecho y se devuelven si el ítem se reabre (idempotente).
            $inventory = app(InventoryService::class);
            if ($status === TreatmentItemStatus::Done && $before !== TreatmentItemStatus::Done->value) {
                $inventory->consumeForPlanItem($item, $actor);
            } elseif ($status !== TreatmentItemStatus::Done && $before === TreatmentItemStatus::Done->value) {
                $inventory->restoreForPlanItem($item, $actor);
            }

            // Solo en la transición a hecho y dentro de la misma transacción: si el odontograma falla, el ítem no queda hecho a medias.
            if ($status === TreatmentItemStatus::Done && $before !== TreatmentItemStatus::Done->value) {
                app(TreatmentOdontogramSync::class)->afterItemMarkedDone($item->fresh(['plan.patient', 'service']), $actor);
            }
        });
    }

    public function close(TreatmentPlan $plan, string $reason, User $actor): void
    {
        $this->authorize($actor, 'plans.manage');
        $reason = trim($reason);

        if (mb_strlen($reason) < 5) {
            throw new DomainRuleException('Indica el motivo del cierre del plan.');
        }

        DB::transaction(function () use ($plan, $reason, $actor): void {
            $plan = $this->lock($plan);

            if ($plan->status === TreatmentPlanStatus::Closed) {
                throw new DomainRuleException('Este plan ya está cerrado.');
            }

            $before = $plan->status->value;
            $plan->update(['status' => TreatmentPlanStatus::Closed, 'closure_reason' => mb_substr($reason, 0, 255)]);

            Quote::query()
                ->where('plan_id', $plan->id)
                ->whereIn('status', [QuoteStatus::Draft->value, QuoteStatus::Sent->value])
                ->get()
                ->each(fn (Quote $quote) => $this->quotes->cancel($quote, 'Plan cerrado: '.$reason, $actor));

            $this->audit->log('plan.closed', $plan, ['status' => $before], ['status' => 'closed', 'reason' => $reason]);
        });
    }

    /** Un plan se edita solo en borrador o pendiente, y solo si el presupuesto no fue enviado. */
    private function assertEditable(TreatmentPlan $plan): void
    {
        if (! in_array($plan->status, [TreatmentPlanStatus::Draft, TreatmentPlanStatus::Pending], true)) {
            throw new DomainRuleException('El plan está '.strtolower($plan->status->label()).' y ya no se puede editar.');
        }

        $sent = Quote::query()
            ->where('plan_id', $plan->id)
            ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Accepted->value])
            ->exists();

        if ($sent) {
            throw new DomainRuleException('El presupuesto ya fue enviado: no se puede editar el plan.');
        }
    }

    /** Si el plan está pendiente, su presupuesto en borrador sigue los ítems actuales. */
    private function refreshDraftQuote(TreatmentPlan $plan): void
    {
        if ($plan->status !== TreatmentPlanStatus::Pending) {
            return;
        }

        $draft = Quote::query()->where('plan_id', $plan->id)->where('status', QuoteStatus::Draft->value)->orderByDesc('version')->first();

        if ($draft !== null) {
            $this->quotes->syncDraft($draft, $plan);
        }
    }

    private function lock(TreatmentPlan $plan): TreatmentPlan
    {
        return TreatmentPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
    }

    private function quantity(string $value): string
    {
        // Cantidad entera (1–99): el presupuesto de F1-18 guarda cantidades enteras.
        if (! ctype_digit(trim($value)) || (int) trim($value) < 1 || (int) trim($value) > 99) {
            throw new DomainRuleException('La cantidad debe ser un número entero entre 1 y 99.');
        }

        return (string) (int) trim($value).'.00';
    }

    private function money(string $value, string $label, string $min = '0.00'): Money
    {
        $value = trim(str_replace(',', '.', $value));

        if ($value === '' || ! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value)) {
            throw new DomainRuleException("Revisa el campo de {$label}.");
        }

        $money = Money::of($value);

        if ($money->compareTo($min) < 0) {
            throw new DomainRuleException("El {$label} debe ser mayor o igual a {$min}.");
        }

        return $money;
    }

    private function tooth(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 40);
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new DomainRuleException('No tienes permiso para esta acción del plan.');
        }
    }
}
