<?php

use App\Enums\QuoteStatus;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Services\QuoteService;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    public string $discount = '0.00';

    public ?int $manualServiceId = null;

    public ?int $manualTooth = null;

    public int $manualQuantity = 1;

    public string $signerName = '';

    public function mount(Patient $patient): void
    {
        $this->authorize('viewOdontogram', $patient);
        $this->patient = $patient;
        $this->pullDiscount();
    }

    public function with(): array
    {
        $quote = $this->currentQuote();
        $canSeeAmounts = (bool) auth()->user()?->can('quotes.manage');

        return [
            'quote' => $quote,
            'versions' => $this->versions($quote),
            'gaps' => app(QuoteService::class)->lineGaps($this->patient),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
            'canSeeAmounts' => $canSeeAmounts,
            'previewTotal' => $canSeeAmounts ? $this->previewTotal($quote) : null,
        ];
    }

    public function generate(QuoteService $quotes): void
    {
        $quote = $quotes->openDraft($this->patient);
        $quotes->syncFindings($quote);
        $this->pullDiscount();
        session()->flash('status', 'Presupuesto actualizado desde los hallazgos.');
    }

    public function addManual(QuoteService $quotes, ?int $findingId = null): void
    {
        $quote = $quotes->openDraft($this->patient);
        $service = Service::query()->findOrFail($this->manualServiceId);
        $quotes->addManualItem(
            $quote,
            $service,
            $this->manualQuantity,
            $this->manualTooth,
            $findingId,
        );
        $this->reset('manualServiceId', 'manualTooth');
        $this->manualQuantity = 1;
        $this->pullDiscount();
        session()->flash('status', 'Ítem agregado.');
    }

    public function removeItem(QuoteService $quotes, int $itemId): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $item = $quote->items()->whereKey($itemId)->firstOrFail();
        $quotes->removeItem($quote, $item);
        $this->pullDiscount();
    }

    public function saveDiscount(QuoteService $quotes): void
    {
        $quote = $quotes->openDraft($this->patient);
        $quotes->setDiscount($quote, $this->typedDiscount());
        $this->pullDiscount();
        session()->flash('status', 'Descuento aplicado.');
    }

    public function acceptQuote(QuoteService $quotes): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $quotes->accept($quote);
        session()->flash('status', 'Presupuesto aprobado. Caja ya puede cobrarlo.');
    }

    public function rejectQuote(QuoteService $quotes): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $quotes->reject($quote);
        session()->flash('status', 'Presupuesto rechazado.');
    }

    public function sendQuote(QuoteService $quotes): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $quotes->send($quote);
        session()->flash('status', 'Presupuesto marcado como enviado. No se envió correo ni WhatsApp.');
    }

    public function newVersion(QuoteService $quotes): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $quotes->createVersion($quote);
        $this->pullDiscount();
        session()->flash('status', 'Nueva versión en borrador.');
    }

    public function acceptInClinic(QuoteService $quotes): void
    {
        $quote = $this->currentQuote();

        if ($quote === null) {
            return;
        }

        $quotes->acceptInClinic($quote, $this->signerName);
        $this->signerName = '';
        session()->flash('status', 'Presupuesto aceptado con firma en consultorio. Caja ya puede cobrarlo.');
    }

    private function currentQuote(): ?Quote
    {
        $draft = Quote::query()
            ->where('patient_id', $this->patient->id)
            ->where('status', QuoteStatus::Draft)
            ->with(['items.service', 'signatures'])
            ->first();

        if ($draft !== null) {
            return $draft;
        }

        return Quote::query()
            ->where('patient_id', $this->patient->id)
            ->latest('id')
            ->with(['items.service', 'signatures'])
            ->first();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Quote>
     */
    private function versions(?Quote $quote): \Illuminate\Support\Collection
    {
        if ($quote === null) {
            return collect();
        }

        return Quote::query()
            ->where('patient_id', $this->patient->id)
            ->where('number', $quote->number)
            ->orderBy('version')
            ->get(['id', 'version', 'status', 'number']);
    }

    private function pullDiscount(): void
    {
        $quote = $this->currentQuote();
        $this->discount = $quote === null ? '0.00' : (string) $quote->discount_total;
    }

    private function typedDiscount(): Money
    {
        $raw = str_replace(',', '.', trim($this->discount));

        if ($raw === '' || ! is_numeric($raw)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'discount' => 'Escribe el descuento en soles, por ejemplo 10.00.',
            ]);
        }

        return Money::of($raw);
    }

    private function previewTotal(?Quote $quote): ?string
    {
        if ($quote === null || ! $quote->isDraft()) {
            return $quote === null ? null : MoneyFormatter::format($quote->total);
        }

        $raw = str_replace(',', '.', trim($this->discount));

        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        $discount = Money::of($raw);
        $subtotal = $quote->items->reduce(
            fn (Money $carry, $item): Money => $carry->plus($item->lineSubtotal()),
            Money::zero(),
        );

        if ($discount->isNegative() || $discount->compareTo($subtotal) > 0) {
            return null;
        }

        return MoneyFormatter::format($subtotal->minus($discount));
    }
}; ?>

<div>
    <x-page-header
        :title="'Presupuesto'"
        :subtitle="$patient->full_name.' · '.$patient->clinical_record_number"
        :back="route('patients.odontogram', $patient)"
    >
        <x-slot:actions>
            @can('create', App\Models\Quote::class)
                <button type="button" wire:click="generate" class="btn-primary">
                    {{ $quote?->isDraft() ? 'Actualizar desde hallazgos' : 'Generar desde hallazgos' }}
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-ok/30 bg-ok-50 px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-danger/30 bg-danger-50 px-4 py-2 text-sm text-ink">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if ($quote === null)
        <section class="card p-8 text-center">
            <p class="text-sm text-mute">Todavía no hay presupuesto. Se arma con los hallazgos del odontograma vigente.</p>
        </section>
    @else
        <section class="card p-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-lg font-semibold text-ink">{{ $quote->number }} · v{{ $quote->version }}</h2>
                <span class="text-sm font-medium text-mute">{{ $quote->status->label() }}</span>
            </div>
            @if ($versions->count() > 1)
                <p class="mt-2 text-xs text-mute">
                    Versiones:
                    @foreach ($versions as $row)
                        <span class="mr-2">v{{ $row->version }} {{ $row->status->label() }}</span>
                    @endforeach
                </p>
            @endif
            @if ($quote->signatures->isNotEmpty())
                <p class="mt-2 text-xs text-mute">
                    Firma:
                    {{ $quote->signatures->last()->signer_name }}
                    · {{ $quote->accepted_via === 'in_clinic' ? 'en consultorio' : $quote->accepted_via }}
                </p>
            @endif

            <ul class="mt-4 divide-y divide-line text-sm">
                @forelse ($quote->items as $item)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-testid="linea-presupuesto" wire:key="item-{{ $item->id }}">
                        <div>
                            <p class="font-medium text-ink">{{ $item->description }}</p>
                            <p class="text-xs text-mute">Cantidad {{ $item->quantity }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @if ($canSeeAmounts)
                                <span>{{ \App\Support\MoneyFormatter::format($item->line_total) }}</span>
                            @endif
                            @if ($quote->isDraft())
                                @can('update', $quote)
                                    <button type="button" wire:click="removeItem({{ $item->id }})" class="text-xs text-danger hover:underline">Quitar</button>
                                @endcan
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="py-3 text-mute">Sin líneas. Genera desde hallazgos o agrega un servicio.</li>
                @endforelse
            </ul>

            @if ($canSeeAmounts)
                <dl class="mt-4 grid gap-1 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-mute">Descuento</dt>
                        <dd>{{ \App\Support\MoneyFormatter::format($quote->discount_total) }}</dd>
                    </div>
                    <div>
                        <dt class="text-mute">Total</dt>
                        <dd class="font-semibold text-ink" data-testid="total-presupuesto">{{ $previewTotal }}</dd>
                    </div>
                    @if ($quote->isAccepted())
                        <div>
                            <dt class="text-mute">Saldo</dt>
                            <dd>{{ \App\Support\MoneyFormatter::format($quote->balanceDue()) }}</dd>
                        </div>
                    @endif
                </dl>
            @endif
        </section>
    @endif

    @if ($gaps->isNotEmpty())
        <section class="card mt-4 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Hallazgos sin línea</h2>
            <ul class="mt-3 space-y-3 text-sm">
                @foreach ($gaps as $gap)
                    <li class="rounded-lg border border-line p-3" wire:key="gap-{{ $gap['finding']->id }}">
                        <p class="font-medium text-ink">
                            {{ $gap['finding']->catalog?->name ?? $gap['finding']->finding_code }}
                            @if ($gap['finding']->tooth)
                                · pieza {{ $gap['finding']->tooth }}
                            @endif
                        </p>
                        @if ($gap['missing_price'])
                            <p class="mt-1 text-danger">Falta definir el precio de {{ $gap['service']->name }}.</p>
                        @elseif ($gap['manual'] && auth()->user()?->can('quotes.manage'))
                            <p class="mt-1 text-xs text-mute">Sin regla hallazgo → servicio. Elige un servicio del catálogo.</p>
                            <button type="button" wire:click="addManual({{ $gap['finding']->id }})" class="btn-outline mt-2 text-xs" @disabled(! $manualServiceId)>
                                Agregar al hallazgo
                            </button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @can('create', App\Models\Quote::class)
        <section class="card mt-4 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Ítem manual</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_8rem_6rem_auto] sm:items-end">
                <label class="block text-sm">
                    <span class="text-mute">Servicio</span>
                    <select wire:model="manualServiceId" class="input mt-1 w-full">
                        <option value="">Elegir…</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}">{{ $service->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-mute">Pieza</span>
                    <input type="number" wire:model="manualTooth" class="input mt-1 w-full" placeholder="FDI" />
                </label>
                <label class="block text-sm">
                    <span class="text-mute">Cantidad</span>
                    <input type="number" min="1" max="99" wire:model="manualQuantity" class="input mt-1 w-full" />
                </label>
                <button type="button" wire:click="addManual" class="btn-primary" @disabled(! $manualServiceId)>Agregar</button>
            </div>

            @if ($quote?->isDraft())
                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="block text-sm">
                        <span class="text-mute">Descuento (S/)</span>
                        <input wire:model.live="discount" class="input mt-1 w-32" inputmode="decimal" />
                    </label>
                    <button type="button" wire:click="saveDiscount" class="btn-outline">Aplicar descuento</button>
                    @if ($previewTotal)
                        <p class="text-sm text-mute">Vista previa {{ $previewTotal }}</p>
                    @endif
                </div>
            @endif
        </section>
    @endcan

    @if ($quote)
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($quote->isDraft())
                @can('send', $quote)
                    <button type="button" wire:click="sendQuote" class="btn-outline">Marcar enviado</button>
                @endcan
                @can('accept', $quote)
                    <button type="button" wire:click="acceptQuote" wire:confirm="¿Aprobar este presupuesto? Después caja podrá cobrarlo." class="btn-primary">Aprobar</button>
                    <button type="button" wire:click="rejectQuote" wire:confirm="¿Rechazar este presupuesto?" class="btn-outline">Rechazar</button>
                @endcan
            @endif
            @can('version', $quote)
                <button type="button" wire:click="newVersion" class="btn-outline">Nueva versión</button>
            @endcan
        </div>
        @can('accept', $quote)
            @if (in_array($quote->status, [\App\Enums\QuoteStatus::Draft, \App\Enums\QuoteStatus::Sent], true))
                <section class="card mt-4 p-4">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Firma en consultorio</h2>
                    <p class="mt-1 text-xs text-mute">No envía correo ni WhatsApp. Queda constancia del nombre.</p>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="block text-sm">
                            <span class="text-mute">Nombre de quien acepta</span>
                            <input wire:model="signerName" class="input mt-1 w-64" maxlength="200" />
                        </label>
                        <button type="button" wire:click="acceptInClinic" class="btn-primary">Aceptar y firmar</button>
                    </div>
                </section>
            @endif
        @endcan
    @endif
</div>
