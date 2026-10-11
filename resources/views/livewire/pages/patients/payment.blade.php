<?php

use App\Enums\PaymentMethod;
use App\Exceptions\DomainRuleException;
use App\Models\CashSession;
use App\Models\Patient;
use App\Models\Room;
use App\Services\CashSessionService;
use App\Services\PatientBalance;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public Patient $patient;

    public string $amount = '';

    public string $method = 'cash';

    public string $reference = '';

    public string $paid_date = '';

    public string $paid_time = '12:00';

    public string $notes = '';

    public ?int $room_id = null;

    /** @var array<int, array{quote_id: int, amount: string, label: string}> */
    public array $allocationRows = [];

    public function mount(Patient $patient, PatientBalance $balances, PaymentService $payments): void
    {
        abort_unless(auth()->user()?->can('registerPayment', $patient), 403);

        $this->patient = $patient;
        $this->paid_date = ClinicClock::today()->toDateString();

        $firstRoom = Room::query()->where('is_active', true)->orderBy('sort_order')->value('id');
        $this->room_id = $firstRoom !== null ? (int) $firstRoom : null;

        if ($this->amount !== '') {
            $this->refreshSuggestions($payments);
        }
    }

    public function updatedAmount(PaymentService $payments): void
    {
        $this->refreshSuggestions($payments);
    }

    private function refreshSuggestions(PaymentService $payments): void
    {
        if ($this->amount === '' || ! is_numeric($this->amount)) {
            $this->allocationRows = [];

            return;
        }

        $suggestions = $payments->suggestAllocations($this->patient, $this->amount);
        $this->allocationRows = $suggestions->map(fn (array $row) => [
            'quote_id' => $row['quote']->id,
            'amount' => (string) $row['amount'],
            'label' => $row['quote']->number.' (saldo '.MoneyFormatter::format($row['quote']->balanceDue()).')',
        ])->values()->all();
    }

    public function register(PaymentService $payments, CashSessionService $cashSessions): void
    {
        abort_unless(auth()->user()?->can('registerPayment', $this->patient), 403);

        $allocations = collect($this->allocationRows)
            ->filter(fn (array $row) => is_numeric($row['amount'] ?? null) && (float) $row['amount'] > 0)
            ->map(fn (array $row) => [
                'quote_id' => (int) $row['quote_id'],
                'amount' => $row['amount'],
            ])
            ->values()
            ->all();

        $cashSessionId = null;

        if ($this->method === PaymentMethod::Cash->value && $this->room_id !== null) {
            $user = auth()->user();
            $room = Room::query()->findOrFail($this->room_id);
            $session = $cashSessions->findOpenForUserAndRoom($user, $room);
            $cashSessionId = $session?->id;
        }

        try {
            $payment = $payments->register([
                'patient_id' => $this->patient->id,
                'amount' => $this->amount,
                'method' => $this->method,
                'reference' => $this->reference,
                'paid_date' => $this->paid_date,
                'paid_time' => $this->paid_time,
                'notes' => $this->notes,
                'cash_session_id' => $cashSessionId,
            ], $allocations);
        } catch (DomainRuleException $exception) {
            $this->addError('form', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Cobro '.$payment->number.' registrado.');

        $this->redirect(route('payments.receipt', $payment), navigate: true);
    }

    public function with(PatientBalance $balances): array
    {
        return [
            'owed' => $balances->owed($this->patient),
            'credit' => $balances->credit($this->patient),
            'rooms' => Room::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'methods' => PaymentMethod::cases(),
            'pendingAfter' => $this->pendingAfterHint($balances),
            'creditAfter' => $this->creditAfterHint($balances),
        ];
    }

    private function pendingAfterHint(PatientBalance $balances): ?string
    {
        if ($this->amount === '' || ! is_numeric($this->amount)) {
            return null;
        }

        $pay = Money::of($this->amount);
        $allocated = collect($this->allocationRows)->reduce(
            fn (Money $carry, array $row) => $carry->plus($row['amount'] ?? 0),
            Money::zero()
        );
        $owed = $balances->owed($this->patient)->minus($allocated);

        if ($allocated->compareTo($pay) < 0) {
            return null;
        }

        if ($owed->compareTo('0') > 0) {
            return 'Quedará un saldo pendiente de '.MoneyFormatter::format($owed);
        }

        return null;
    }

    private function creditAfterHint(PatientBalance $balances): ?string
    {
        if ($this->amount === '' || ! is_numeric($this->amount)) {
            return null;
        }

        $pay = Money::of($this->amount);
        $allocated = collect($this->allocationRows)->reduce(
            fn (Money $carry, array $row) => $carry->plus($row['amount'] ?? 0),
            Money::zero()
        );
        $unallocated = $pay->minus($allocated);

        if ($unallocated->compareTo('0') > 0) {
            return 'Quedará '.MoneyFormatter::format($unallocated).' como saldo a favor';
        }

        return null;
    }
}; ?>

<div>
    <x-page-header :title="'Registrar cobro'" :subtitle="$patient->full_name" :back="route('patients.show', $patient)">
        <x-slot:actions>
            <a href="{{ route('cash.session') }}" wire:navigate class="btn-outline">Caja</a>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <div class="card p-4 text-sm">
            <p class="text-mute">Saldo por presupuestos</p>
            <p class="text-lg font-semibold text-ink">{{ \App\Support\MoneyFormatter::format($owed) }}</p>
        </div>
        <div class="card p-4 text-sm">
            <p class="text-mute">Saldo a favor</p>
            <p class="text-lg font-semibold text-ink">{{ \App\Support\MoneyFormatter::format($credit) }}</p>
        </div>
    </div>

    @error('form')
        <div class="mb-4 rounded-lg border border-danger/30 bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</div>
    @enderror

    <form wire:submit="register" class="card max-w-2xl space-y-4 p-5">
        <div>
            <label class="label" for="amount">Monto (S/)</label>
            <input id="amount" type="number" step="0.01" min="0.01" wire:model.live="amount" class="input w-full" required />
            <div class="mt-2 flex flex-wrap gap-2">
                @if ($owed->compareTo('0') > 0)
                    <button type="button" class="btn-outline text-xs" wire:click="$set('amount', '{{ (string) $owed }}')">Total adeudado</button>
                    <button type="button" class="btn-outline text-xs" wire:click="$set('amount', '{{ (string) $owed->dividedBy(2) }}')">50 %</button>
                @endif
            </div>
        </div>

        <div>
            <span class="label">Medio de pago</span>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($methods as $case)
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-sm"
                        style="border-color: {{ $case->color() }}; {{ $method === $case->value ? 'background:'.$case->color().'22' : '' }}">
                        <input type="radio" wire:model.live="method" value="{{ $case->value }}" class="sr-only" />
                        {{ $case->label() }}
                    </label>
                @endforeach
            </div>
        </div>

        @if ($method === 'cash')
            <div>
                <label class="label" for="room_id">Sillón (sede de caja)</label>
                <select id="room_id" wire:model="room_id" class="input w-full">
                    @foreach ($rooms as $room)
                        <option value="{{ $room->id }}">{{ $room->name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-mute">Debes tener la caja abierta en este sillón para cobrar en efectivo.</p>
            </div>
        @endif

        @if (in_array($method, ['yape', 'plin', 'transfer', 'card'], true))
            <div>
                <label class="label" for="reference">N.º de operación</label>
                <input id="reference" type="text" wire:model="reference" class="input w-full" minlength="4" maxlength="40" required />
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="paid_date">Fecha del cobro</label>
                <input id="paid_date" type="date" wire:model="paid_date" class="input w-full" required />
            </div>
            <div>
                <label class="label" for="paid_time">Hora</label>
                <input id="paid_time" type="time" wire:model="paid_time" class="input w-full" required />
            </div>
        </div>

        @if ($allocationRows !== [])
            <div>
                <h2 class="mb-2 text-sm font-semibold text-ink">Asignación a presupuestos</h2>
                <ul class="space-y-2 text-sm">
                    @foreach ($allocationRows as $index => $row)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-line px-3 py-2">
                            <span>{{ $row['label'] }}</span>
                            <input type="number" step="0.01" wire:model.live="allocationRows.{{ $index }}.amount" class="input w-28 text-right" />
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($pendingAfter)
            <p class="text-sm text-warn">{{ $pendingAfter }}</p>
        @endif
        @if ($creditAfter)
            <p class="text-sm text-teal-700">{{ $creditAfter }}</p>
        @endif

        <div>
            <label class="label" for="notes">Notas</label>
            <input id="notes" type="text" wire:model="notes" class="input w-full" maxlength="255" />
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('patients.show', $patient) }}" wire:navigate class="btn-outline">Cancelar</a>
            <button type="submit" class="btn-primary">Registrar cobro</button>
        </div>
    </form>
</div>
