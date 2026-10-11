<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Patient;
use App\Models\Payment;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'desde', history: true)]
    public string $from = '';

    #[Url(as: 'hasta', history: true)]
    public string $to = '';

    #[Url(as: 'metodo', history: true)]
    public string $method = '';

    #[Url(as: 'paciente', history: true)]
    public string $patient = '';

    #[Url(as: 'estado', history: true)]
    public string $status = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('payments.view'), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return list<string> */
    private function rangeErrors(): array
    {
        $errors = [];

        foreach (['from' => $this->from, 'to' => $this->to] as $key => $value) {
            if ($value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $errors[] = $key === 'from' ? 'La fecha «desde» no es válida.' : 'La fecha «hasta» no es válida.';
            }
        }

        if ($errors === [] && $this->from !== '' && $this->to !== '' && $this->from > $this->to) {
            $errors[] = 'La fecha «desde» es posterior a «hasta».';
        }

        return $errors;
    }

    /** Consulta base: aislada por clinic_id mediante BelongsToClinic. */
    private function query(): \Illuminate\Database\Eloquent\Builder
    {
        $query = Payment::query()->with(['patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number']);

        if ($this->from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from)) {
            $query->where('paid_at', '>=', \App\Support\ClinicClock::fromLocal($this->from, '00:00'));
        }

        if ($this->to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to)) {
            $query->where('paid_at', '<', \App\Support\ClinicClock::fromLocal($this->to, '00:00')->addDay());
        }

        if (in_array($this->method, array_column(PaymentMethod::cases(), 'value'), true)) {
            $query->where('method', $this->method);
        }

        if (in_array($this->status, [\App\Enums\PaymentStatus::Valid->value, \App\Enums\PaymentStatus::Voided->value], true)) {
            $query->where('status', $this->status);
        }

        if (trim($this->patient) !== '') {
            $term = trim($this->patient);
            $query->whereIn('patient_id', Patient::query()->search($term)->select('id'));
        }

        return $query;
    }

    public function with(): array
    {
        $errors = $this->rangeErrors();
        $base = $errors === [] ? $this->query() : null;

        return [
            'errors' => $errors,
            'payments' => $base?->orderByDesc('paid_at')->orderByDesc('id')->paginate(20) ?? collect(),
            'total' => $base
                ? \App\Support\MoneyFormatter::format(Money::of((string) (clone $base)->where('status', \App\Enums\PaymentStatus::Valid->value)->selectRaw('COALESCE(SUM(amount), 0) AS total')->value('total')))
                : null,
            'methods' => PaymentMethod::cases(),
            'statuses' => \App\Enums\PaymentStatus::cases(),
            'hasFilters' => $this->from !== '' || $this->to !== '' || $this->method !== '' || $this->patient !== '' || $this->status !== '',
        ];
    }
}; ?>

<div>
    <x-page-header title="Cobros" subtitle="Todos los cobros de la clínica, con filtros." back="{{ route('cash.session') }}" />

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-5" role="search" aria-label="Filtrar cobros" novalidate>
        <x-input name="from" type="date" label="Desde" wire:model.live.debounce.300ms="from" />
        <x-input name="to" type="date" label="Hasta" wire:model.live.debounce.300ms="to" />
        <x-select name="method" label="Método" wire:model.live="method" :placeholder="null">
            <option value="">Todos</option>
            @foreach ($methods as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <x-select name="status" label="Estado" wire:model.live="status" :placeholder="null">
            <option value="">Todos</option>
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->value === 'valid' ? 'Vigente' : 'Anulado' }}</option>
            @endforeach
        </x-select>
        <x-input name="patient" label="Paciente" wire:model.live.debounce.300ms="patient" hint="Nombre, apellido, HC o DNI" />
    </form>

    @foreach ($errors as $error)
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $error }}</p>
    @endforeach

    @if ($errors === [])
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <p class="text-sm text-ink-2">Total vigente en el filtro: <span class="font-bold tabular-nums text-ink">{{ $total }}</span></p>
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('from', ''); $set('to', ''); $set('method', ''); $set('patient', ''); $set('status', '')">Limpiar filtros</button>
            @endif
        </div>

        @if ($payments->isEmpty())
            <div class="card">
                <x-empty-state icon="ph-receipt" title="No hay cobros con estos filtros">
                    Prueba con otro rango de fechas o quita algún filtro.
                </x-empty-state>
            </div>
        @else
            <div class="card overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <caption class="sr-only">Cobros de la clínica</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Recibo</th>
                            <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                            <th scope="col" class="px-4 py-3 font-medium">Paciente</th>
                            <th scope="col" class="px-4 py-3 font-medium">Método</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Monto</th>
                            <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr class="border-t border-line">
                                <td class="px-4 py-3 font-mono text-xs">{{ $payment->number }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ \App\Support\ClinicClock::toLocal($payment->paid_at)->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('patients.show', $payment->patient_id) }}" wire:navigate class="font-medium text-ink hover:underline">{{ $payment->patient?->full_name }}</a>
                                    <p class="text-xs text-mute">{{ $payment->patient?->clinical_record_number }}</p>
                                </td>
                                <td class="px-4 py-3">{{ $payment->method->label() }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($payment->amount) }}</td>
                                <td class="px-4 py-3">{{ $payment->status === \App\Enums\PaymentStatus::Valid ? 'Vigente' : 'Anulado' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('payments.receipt', $payment) }}" class="btn-ghost text-sm">Ver recibo</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        @endif
    @endif
</div>
