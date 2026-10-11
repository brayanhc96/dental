<?php

use App\Enums\QuoteStatus;
use App\Enums\TreatmentItemStatus;
use App\Enums\TreatmentPlanStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Services\PlanQuoteService;
use App\Services\TreatmentPlanService;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Panel «Plan y presupuesto» dentro de la ficha del paciente (Oleada 3b).
 * Ítems manuales desde el catálogo; sin sugerencias del odontograma.
 */
new class extends Component
{
    #[Locked]
    public int $patientId = 0;

    public ?int $planId = null;

    public string $newTitle = '';

    public ?int $serviceId = null;

    public string $quantity = '1';

    public string $discount = '0.00';

    public string $tooth = '';

    public string $closeReason = '';

    public string $decisionReason = '';

    public ?int $decisionQuoteId = null;

    public function mount(int $patientId): void
    {
        abort_unless(auth()->user()?->can('plans.view'), 403);
        $this->patientId = $patientId;
        $this->planId = TreatmentPlan::query()->where('patient_id', $patientId)->orderByDesc('id')->value('id');
    }

    public function selectPlan(int $id): void
    {
        $this->planId = $this->plansQuery()->whereKey($id)->value('id');
        $this->resetErrorBag();
    }

    public function createPlan(TreatmentPlanService $plans): void
    {
        $this->run(function () use ($plans) {
            $plan = $plans->create($this->patient(), $this->newTitle, auth()->user());
            $this->planId = $plan->id;
            $this->newTitle = '';
            session()->flash('status', 'Plan creado en borrador.');
        });
    }

    public function addItem(TreatmentPlanService $plans): void
    {
        $this->run(function () use ($plans) {
            $plan = $this->currentPlan();
            $service = Service::query()->findOrFail((int) $this->serviceId);
            $plans->addItem($plan, $service, $this->quantity, $this->discount, $this->tooth, auth()->user());
            $this->quantity = '1';
            $this->discount = '0.00';
            $this->tooth = '';
            $this->serviceId = null;
            session()->flash('status', 'Ítem agregado al plan.');
        });
    }

    public function removeItem(int $id, TreatmentPlanService $plans): void
    {
        $this->run(function () use ($id, $plans) {
            $item = TreatmentPlanItem::query()->whereKey($id)->where('plan_id', $this->currentPlan()->id)->firstOrFail();
            $plans->removeItem($item, auth()->user());
        });
    }

    public function confirmPlan(TreatmentPlanService $plans): void
    {
        $this->run(function () use ($plans) {
            $quote = $plans->confirm($this->currentPlan(), auth()->user());
            session()->flash('status', 'Plan confirmado. Presupuesto '.$quote->number.' (versión '.$quote->version.') en borrador.');
        });
    }

    public function sendQuote(int $id, PlanQuoteService $quotes): void
    {
        $this->run(function () use ($id, $quotes) {
            $quotes->send($this->quoteOf($id), auth()->user());
            session()->flash('status', 'Presupuesto enviado. Vence en '.PlanQuoteService::VALIDITY_DAYS.' días.');
        });
    }

    public function acceptQuote(int $id, PlanQuoteService $quotes): void
    {
        $this->run(function () use ($id, $quotes) {
            $quote = $quotes->accept($this->quoteOf($id), auth()->user());
            session()->flash('status', $quote->status === \App\Enums\QuoteStatus::Expired
                ? 'El presupuesto había caducado: se marcó como caducado.'
                : 'Presupuesto aceptado. El plan queda activo.');
        });
    }

    public function rejectQuote(int $id, PlanQuoteService $quotes): void
    {
        $this->run(function () use ($quotes) {
            $quotes->reject($this->quoteOf($id), $this->decisionReason, auth()->user());
            $this->decisionReason = '';
            $this->decisionQuoteId = null;
            session()->flash('status', 'Presupuesto rechazado. El plan vuelve a borrador.');
        });
    }

    public function cancelQuote(int $id, PlanQuoteService $quotes): void
    {
        $this->run(function () use ($quotes) {
            $quotes->cancel($this->quoteOf($id), $this->decisionReason, auth()->user());
            $this->decisionReason = '';
            $this->decisionQuoteId = null;
            session()->flash('status', 'Presupuesto cancelado.');
        });
    }

    public function setItemDone(int $id, TreatmentPlanService $plans): void
    {
        $this->run(function () use ($id, $plans) {
            $item = TreatmentPlanItem::query()->whereKey($id)->where('plan_id', $this->currentPlan()->id)->firstOrFail();
            $plans->setItemStatus($item, \App\Enums\TreatmentItemStatus::Done, auth()->user());
            session()->flash('status', 'Ítem marcado como hecho.');
        });
    }

    public function closePlan(TreatmentPlanService $plans): void
    {
        $this->run(function () use ($plans) {
            $plans->close($this->currentPlan(), $this->closeReason, auth()->user());
            $this->closeReason = '';
            session()->flash('status', 'Plan cerrado.');
        });
    }

    private function run(\Closure $action): void
    {
        $this->resetErrorBag();

        try {
            $action();
        } catch (DomainRuleException $exception) {
            $this->addError('form', $exception->getMessage());
        }
    }

    private function patient(): Patient
    {
        return Patient::query()->findOrFail($this->patientId);
    }

    private function plansQuery()
    {
        return TreatmentPlan::query()->where('patient_id', $this->patientId);
    }

    private function currentPlan(): TreatmentPlan
    {
        return $this->plansQuery()->whereKey((int) $this->planId)->firstOrFail();
    }

    private function quoteOf(int $id): Quote
    {
        return Quote::query()->whereKey($id)->where('patient_id', $this->patientId)->firstOrFail();
    }

    public function with(): array
    {
        $plans = $this->plansQuery()->orderByDesc('id')->get();
        $plan = $this->planId ? $plans->firstWhere('id', $this->planId) : null;

        return [
            'plans' => $plans,
            'plan' => $plan,
            'items' => $plan ? $plan->items()->get() : collect(),
            'quotes' => $plan ? $plan->quotes()->get() : collect(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
            'canManage' => auth()->user()?->can('plans.manage') ?? false,
            'canSend' => auth()->user()?->can('quotes.send') ?? false,
            'canDecide' => auth()->user()?->can('quotes.accept') ?? false,
            'canCancel' => auth()->user()?->can('quotes.manage') ?? false,
            'today' => ClinicClock::today(),
        ];
    }
}; ?>

@php
    $editable = $plan && in_array($plan->status, [\App\Enums\TreatmentPlanStatus::Draft, \App\Enums\TreatmentPlanStatus::Pending], true)
        && ! $quotes->contains(fn ($q) => in_array($q->status, [\App\Enums\QuoteStatus::Sent, \App\Enums\QuoteStatus::Accepted], true));
    $planTotal = $items->reduce(fn (Money $carry, TreatmentPlanItem $item) => $carry->plus(
        \App\Support\Money::of($item->unit_price)->multipliedBy((string) $item->quantity)->minus($item->discount)
    ), \App\Support\Money::zero());
@endphp

<div class="space-y-4">
    @if (session('status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @error('form')
        <p class="rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    <div class="grid gap-4 nav:grid-cols-[280px_minmax(0,1fr)]">
        {{-- Listado de planes --}}
        <section class="card space-y-3 p-4" aria-labelledby="plans-title">
            <h2 id="plans-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Planes del paciente</h2>

            @if ($plans->isEmpty())
                <p class="text-sm text-mute">Aún no hay planes de tratamiento.</p>
            @else
                <ul class="space-y-2">
                    @foreach ($plans as $p)
                        <li>
                            <button type="button" wire:click="selectPlan({{ $p->id }})" aria-current="{{ $planId === $p->id ? 'true' : 'false' }}"
                                    @class(['w-full rounded-lg border px-3 py-2 text-left text-sm',
                                            'border-accent bg-card text-ink' => $planId === $p->id,
                                            'border-line text-ink-2 hover:border-line-field' => $planId !== $p->id])>
                                <span class="block font-semibold">{{ $p->title }}</span>
                                <span class="block text-xs text-mute">{{ $p->status->label() }} · {{ $p->created_at?->format('d/m/Y') }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($canManage)
                <form wire:submit="createPlan" class="space-y-2 border-t border-line pt-3" novalidate>
                    <x-input name="newTitle" label="Nuevo plan" wire:model="newTitle" maxlength="120" hint="Ej.: Rehabilitación superior" />
                    <button type="submit" class="btn-outline w-full" wire:loading.attr="disabled">Crear plan en borrador</button>
                </form>
            @endif
        </section>

        {{-- Detalle del plan --}}
        <section class="min-w-0 space-y-4" aria-labelledby="plan-detail-title">
            @if (! $plan)
                <div class="card p-5">
                    <x-empty-state icon="ph-first-aid-kit" title="Selecciona o crea un plan">
                        El plan reúne los tratamientos del paciente. Al confirmarlo se genera el presupuesto.
                    </x-empty-state>
                </div>
            @else
                <div class="card space-y-4 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="plan-detail-title" class="font-bold text-ink">{{ $plan->title }}</h2>
                            <p class="text-sm text-mute">Estado: {{ $plan->status->label() }}</p>
                            @if ($plan->status === \App\Enums\TreatmentPlanStatus::Closed && $plan->closure_reason)
                                <p class="mt-1 text-sm text-ink-2">Motivo del cierre: {{ $plan->closure_reason }}</p>
                            @endif
                        </div>
                        <p class="text-right text-sm">
                            <span class="block text-mute">Total del plan</span>
                            <span class="text-lg font-bold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($planTotal) }}</span>
                        </p>
                    </div>

                    @if ($items->isEmpty())
                        <p class="text-sm text-mute">Sin ítems. Agrega tratamientos del catálogo.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[620px] text-left text-sm">
                                <caption class="sr-only">Ítems del plan {{ $plan->title }}</caption>
                                <thead class="text-xs uppercase tracking-wide text-mute">
                                    <tr>
                                        <th scope="col" class="px-2 py-2 font-medium">Tratamiento</th>
                                        <th scope="col" class="px-2 py-2 font-medium">Pieza</th>
                                        <th scope="col" class="px-2 py-2 text-right font-medium">Cant.</th>
                                        <th scope="col" class="px-2 py-2 text-right font-medium">Precio</th>
                                        <th scope="col" class="px-2 py-2 text-right font-medium">Desc.</th>
                                        <th scope="col" class="px-2 py-2 text-right font-medium">Subtotal</th>
                                        <th scope="col" class="px-2 py-2 font-medium">Estado</th>
                                        <th scope="col" class="px-2 py-2"><span class="sr-only">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($items as $item)
                                        @php($lineSubtotal = \App\Support\Money::of($item->unit_price)->multipliedBy((string) $item->quantity)->minus($item->discount))
                                        <tr class="border-t border-line">
                                            <td class="px-2 py-2 text-ink">{{ $item->description }}</td>
                                            <td class="px-2 py-2">{{ $item->tooth_fdi ?: '—' }}</td>
                                            <td class="px-2 py-2 text-right tabular-nums">{{ $item->quantity }}</td>
                                            <td class="px-2 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($item->unit_price) }}</td>
                                            <td class="px-2 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($item->discount) }}</td>
                                            <td class="px-2 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($lineSubtotal) }}</td>
                                            <td class="px-2 py-2">{{ $item->status->label() }}</td>
                                            <td class="px-2 py-2 text-right whitespace-nowrap">
                                                @if ($editable && $canManage)
                                                    <button type="button" wire:click="removeItem({{ $item->id }})" wire:confirm="¿Quitar este ítem del plan?" class="btn-ghost text-sm">Quitar</button>
                                                @endif
                                                @if ($plan->status === \App\Enums\TreatmentPlanStatus::Active && $item->status !== \App\Enums\TreatmentItemStatus::Done && $canManage)
                                                    <button type="button" wire:click="setItemDone({{ $item->id }})" class="btn-ghost text-sm">Marcar hecho</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if ($editable && $canManage)
                        <form wire:submit="addItem" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 nav:grid-cols-4" novalidate>
                            <div class="sm:col-span-2 nav:col-span-2">
                                <x-select name="serviceId" label="Tratamiento del catálogo" wire:model="serviceId" placeholder="Elige un servicio">
                                    @foreach ($services as $service)
                                        <option value="{{ $service->id }}">{{ $service->code }} · {{ $service->name }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <x-input name="quantity" label="Cantidad" wire:model="quantity" inputmode="decimal" />
                            <x-input name="discount" label="Descuento (S/)" wire:model="discount" inputmode="decimal" />
                            <x-input name="tooth" label="Pieza o zona (opcional)" wire:model="tooth" maxlength="40" hint="Texto libre, ej. 16 o superior." />
                            <div class="flex items-end">
                                <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">Agregar ítem</button>
                            </div>
                        </form>
                    @endif

                    @if ($plan->status === \App\Enums\TreatmentPlanStatus::Draft && $canManage && $items->isNotEmpty())
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            <p class="text-sm text-ink-2">Al confirmar se genera el presupuesto por {{ \App\Support\MoneyFormatter::format($planTotal) }} con {{ $items->count() }} ítem(es). Después de enviarlo no podrás editar el plan.</p>
                            <button type="button" class="btn-primary" wire:click="confirmPlan" wire:confirm="¿Confirmar el plan y generar el presupuesto por {{ \App\Support\MoneyFormatter::format($planTotal) }}?" wire:loading.attr="disabled">Confirmar plan</button>
                        </div>
                    @endif

                    @if ($canManage && $plan->status !== \App\Enums\TreatmentPlanStatus::Closed && $plan->status !== \App\Enums\TreatmentPlanStatus::Completed)
                        <details class="border-t border-line pt-3 text-sm">
                            <summary class="cursor-pointer font-semibold text-ink-2">Cerrar plan</summary>
                            <form wire:submit="closePlan" class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]" novalidate>
                                <x-input name="closeReason" label="Motivo del cierre" wire:model="closeReason" maxlength="255" />
                                <div class="flex items-end"><button type="submit" class="btn-outline" wire:loading.attr="disabled">Cerrar plan</button></div>
                            </form>
                        </details>
                    @endif
                </div>

                {{-- Presupuestos (versiones) --}}
                <div class="card space-y-4 p-5" aria-labelledby="quotes-title">
                    <h2 id="quotes-title" class="font-bold text-ink">Presupuestos</h2>

                    @if ($quotes->isEmpty())
                        <p class="text-sm text-mute">Todavía no hay presupuesto. Se genera al confirmar el plan.</p>
                    @else
                        <ul class="space-y-3">
                            @foreach ($quotes as $quote)
                                <li class="rounded-lg border border-line p-4">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p class="font-semibold text-ink">{{ $quote->number }} · versión {{ $quote->version }}</p>
                                            <p class="text-sm text-ink-2">
                                                {{ $quote->status->label() }}
                                                @if ($quote->status === \App\Enums\QuoteStatus::Sent && $quote->expires_at)
                                                    · vence el {{ \App\Support\ClinicClock::toLocal($quote->expires_at)->format('d/m/Y') }}
                                                @endif
                                                @if ($quote->decision_reason && in_array($quote->status, [\App\Enums\QuoteStatus::Rejected, \App\Enums\QuoteStatus::Cancelled], true))
                                                    · motivo: {{ $quote->decision_reason }}
                                                @endif
                                            </p>
                                        </div>
                                        <p class="text-right text-sm tabular-nums">
                                            <span class="block text-mute">Total</span>
                                            <span class="font-bold text-ink">{{ \App\Support\MoneyFormatter::format($quote->total) }}</span>
                                        </p>
                                    </div>

                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @if ($quote->status === \App\Enums\QuoteStatus::Draft && $canSend)
                                            <button type="button" wire:click="sendQuote({{ $quote->id }})" class="btn-primary" wire:loading.attr="disabled">Enviar presupuesto</button>
                                        @endif
                                        @if ($quote->status === \App\Enums\QuoteStatus::Sent && $canDecide)
                                            <button type="button" wire:click="acceptQuote({{ $quote->id }})" wire:confirm="¿El paciente aceptó este presupuesto?" class="btn-primary" wire:loading.attr="disabled">Aceptar</button>
                                        @endif
                                    </div>

                                    @if (in_array($quote->status, [\App\Enums\QuoteStatus::Sent, \App\Enums\QuoteStatus::Draft], true) && ($canDecide || $canCancel) && ($quote->status === \App\Enums\QuoteStatus::Sent ? $canDecide : true))
                                        <details class="mt-3 text-sm">
                                            <summary class="cursor-pointer font-semibold text-ink-2">
                                                {{ $quote->status === \App\Enums\QuoteStatus::Sent ? 'Rechazar o cancelar' : 'Cancelar borrador' }}
                                            </summary>
                                            <div class="mt-2 grid gap-3 sm:grid-cols-[1fr_auto]">
                                                <x-input name="decisionReason-{{ $quote->id }}" label="Motivo" wire:model="decisionReason" maxlength="255" />
                                                <div class="flex flex-wrap items-end gap-2">
                                                    @if ($quote->status === \App\Enums\QuoteStatus::Sent && $canDecide)
                                                        <button type="button" wire:click="rejectQuote({{ $quote->id }})" class="btn-outline">Rechazar</button>
                                                    @endif
                                                    @if ($canCancel)
                                                        <button type="button" wire:click="cancelQuote({{ $quote->id }})" class="btn-outline">Cancelar</button>
                                                    @endif
                                                </div>
                                            </div>
                                        </details>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </section>
    </div>
</div>
