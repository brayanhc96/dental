<?php

use App\Enums\TreasuryAccountKind;
use App\Models\TreasuryAccount;
use App\Services\TreasuryService;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'cuenta', history: true)]
    public ?int $selectedId = null;

    /** Formulario abierto: '' ninguno · 'account' nueva cuenta · 'transfer' transferencia · 'correct' corrección. */
    public string $panel = '';

    /** @var array<string, string> */
    public array $account = [];

    /** @var array<string, string> */
    public array $transfer = [];

    /** @var array<string, string> */
    public array $correction = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('treasury.read'), 403);

        $this->resetForms();
    }

    public function selectAccount(int $id): void
    {
        $this->selectedId = TreasuryAccount::query()->findOrFail($id)->id;
    }

    public function openPanel(string $panel): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        $this->resetErrorBag();
        $this->resetForms();
        $this->panel = in_array($panel, ['account', 'transfer', 'correct'], true) ? $panel : '';
    }

    public function closePanel(): void
    {
        $this->panel = '';
        $this->resetErrorBag();
        $this->resetForms();
    }

    public function createAccount(TreasuryService $treasury): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        if (! $this->attempt('account', fn () => $this->selectedId = $treasury->createAccount($this->account)->id)) {
            return;
        }

        $this->done('Cuenta creada.');
    }

    public function doTransfer(TreasuryService $treasury): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        $ok = $this->attempt('transfer', function () use ($treasury): void {
            $from = $this->transfer['from_account_id'] === '' ? null : TreasuryAccount::query()->find((int) $this->transfer['from_account_id']);
            $to = $this->transfer['to_account_id'] === '' ? null : TreasuryAccount::query()->find((int) $this->transfer['to_account_id']);

            if ($from === null || $to === null) {
                throw ValidationException::withMessages(array_filter([
                    'from_account_id' => $from === null ? 'Elige la cuenta origen.' : null,
                    'to_account_id' => $to === null ? 'Elige la cuenta destino.' : null,
                ]));
            }

            $treasury->transfer($from, $to, $this->transfer['amount'], $this->transfer['memo'], $this->transfer['at']);
        });

        if ($ok) {
            $this->done('Transferencia registrada.');
        }
    }

    public function doCorrect(TreasuryService $treasury): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        $ok = $this->attempt('correction', function () use ($treasury): void {
            $account = $this->selectedId === null ? null : TreasuryAccount::query()->find($this->selectedId);

            if ($account === null) {
                throw ValidationException::withMessages(['form' => 'Elige una cuenta.']);
            }

            $treasury->correct($account, $this->correction['amount'], $this->correction['direction'], $this->correction['memo'], $this->correction['at']);
        });

        if ($ok) {
            $this->done('Corrección registrada.');
        }
    }

    public function toggleActive(TreasuryService $treasury): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        $account = TreasuryAccount::query()->findOrFail($this->selectedId);
        $wasActive = $account->is_active;
        $treasury->updateAccount($account, ['is_active' => ! $wasActive]);

        session()->flash('status', $wasActive ? 'Cuenta desactivada.' : 'Cuenta reactivada.');
    }

    public function deleteAccount(TreasuryService $treasury): void
    {
        abort_unless(auth()->user()?->can('treasury.write'), 403);

        $account = TreasuryAccount::query()->findOrFail($this->selectedId);

        if ($this->attempt('delete', fn () => $treasury->deleteAccount($account))) {
            $this->selectedId = null;
            session()->flash('status', 'Cuenta eliminada.');
        }
    }

    /** Ejecuta la escritura y pasa los errores del servicio a «<form>.<campo>». */
    private function attempt(string $form, callable $write): bool
    {
        try {
            $write();
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => [$form.'.'.$key => $messages])->all());

            return false;
        }

        return true;
    }

    private function done(string $message): void
    {
        $this->panel = '';
        $this->resetErrorBag();
        $this->resetForms();
        session()->flash('status', $message);
    }

    private function resetForms(): void
    {
        $this->account = ['name' => '', 'kind' => TreasuryAccountKind::Cash->value, 'opening_balance' => ''];
        $this->transfer = ['from_account_id' => '', 'to_account_id' => '', 'amount' => '', 'memo' => '', 'at' => ''];
        $this->correction = ['direction' => 'in', 'amount' => '', 'memo' => '', 'at' => ''];
    }

    public function with(TreasuryService $treasury): array
    {
        $accounts = $treasury->accounts();
        $balances = $treasury->balances();

        if ($this->selectedId === null || ! $accounts->contains('id', $this->selectedId)) {
            $this->selectedId = $accounts->first()?->id;
        }

        $selected = $accounts->firstWhere('id', $this->selectedId);

        return [
            'accounts' => $accounts,
            'activeAccounts' => $accounts->where('is_active', true)->values(),
            'balances' => $balances,
            'selected' => $selected,
            'entries' => $selected ? $treasury->statement($selected) : collect(),
            'kinds' => TreasuryAccountKind::cases(),
            'canWrite' => (bool) auth()->user()?->can('treasury.write'),
            'maxAt' => ClinicClock::now()->format('Y-m-d\TH:i'),
        ];
    }
}; ?>

<div>
    <x-page-header title="Tesorería" subtitle="Cuentas de caja y banco, transferencias entre cuentas y correcciones. El saldo se calcula con el saldo inicial y los movimientos.">
        @if ($canWrite)
            <x-slot:actions>
                <button type="button" class="btn-outline" wire:click="openPanel('account')" data-testid="nueva-cuenta">
                    <i class="ph-duotone ph-plus" aria-hidden="true"></i> Nueva cuenta
                </button>
                <button type="button" class="btn-primary" wire:click="openPanel('transfer')" @disabled($accounts->count() < 2) data-testid="transferir">
                    <i class="ph-duotone ph-arrows-left-right" aria-hidden="true"></i> Transferir
                </button>
                <button type="button" class="btn-outline" wire:click="openPanel('correct')" @disabled($selected === null) data-testid="corregir">
                    <i class="ph-duotone ph-pencil-simple" aria-hidden="true"></i> Corregir
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canWrite && $panel === 'account')
        <form wire:submit="createAccount" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" aria-label="Nueva cuenta" novalidate>
            <x-input name="account.name" label="Nombre de la cuenta" maxlength="60" wire:model="account.name" />
            <x-select name="account.kind" label="Tipo" wire:model="account.kind" :placeholder="null">
                @foreach ($kinds as $kind)
                    <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                @endforeach
            </x-select>
            <x-money name="account.opening_balance" label="Saldo inicial" hint="Opcional. Por defecto 0.00." wire:model="account.opening_balance" />
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1" data-testid="crear-cuenta">Crear</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    @if ($canWrite && $panel === 'transfer')
        <form wire:submit="doTransfer" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-3" aria-label="Transferir entre cuentas" novalidate>
            @error('transfer.form')<p class="field-error sm:col-span-2 nav:col-span-3" role="alert">{{ $message }}</p>@enderror
            <x-select name="transfer.from_account_id" label="Cuenta origen" placeholder="Elige la cuenta origen" wire:model="transfer.from_account_id">
                @foreach ($activeAccounts as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </x-select>
            <x-select name="transfer.to_account_id" label="Cuenta destino" placeholder="Elige la cuenta destino" wire:model="transfer.to_account_id">
                @foreach ($activeAccounts as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </x-select>
            <x-money name="transfer.amount" label="Monto" wire:model="transfer.amount" />
            <x-input name="transfer.memo" label="Concepto (opcional)" maxlength="500" wire:model="transfer.memo" />
            <x-input name="transfer.at" type="datetime-local" label="Fecha y hora" hint="Opcional. Vacío = ahora." max="{{ $maxAt }}" wire:model="transfer.at" />
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary flex-1" data-testid="confirmar-transferencia">Transferir</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    @if ($canWrite && $panel === 'correct' && $selected)
        <form wire:submit="doCorrect" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-3" aria-label="Corregir saldo de {{ $selected->name }}" novalidate>
            <p class="text-sm font-semibold text-ink sm:col-span-2 nav:col-span-3">Corrección en «{{ $selected->name }}»</p>
            @error('correction.form')<p class="field-error sm:col-span-2 nav:col-span-3" role="alert">{{ $message }}</p>@enderror
            <x-select name="correction.direction" label="Dirección" wire:model="correction.direction" :placeholder="null">
                <option value="in">Corrección de entrada</option>
                <option value="out">Corrección de salida</option>
            </x-select>
            <x-money name="correction.amount" label="Monto" wire:model="correction.amount" />
            <x-input name="correction.at" type="datetime-local" label="Fecha y hora" hint="Opcional. Vacío = ahora." max="{{ $maxAt }}" wire:model="correction.at" />
            <div class="sm:col-span-2">
                <x-input name="correction.memo" label="Concepto (obligatorio)" maxlength="500" wire:model="correction.memo" />
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary flex-1" data-testid="confirmar-correccion">Corregir</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    <div class="grid gap-4 nav:grid-cols-3">
        <section class="card p-4" aria-labelledby="cuentas-titulo">
            <h2 id="cuentas-titulo" class="mb-3 text-sm font-semibold text-ink">Cuentas</h2>

            @if ($accounts->isEmpty())
                <p class="text-sm text-mute">Aún no hay cuentas.</p>
            @else
                <ul class="space-y-1 text-sm" data-testid="lista-cuentas">
                    @foreach ($accounts as $item)
                        @php($balance = $balances[$item->id] ?? $item->opening_balance)
                        <li wire:key="cuenta-{{ $item->id }}">
                            <button type="button" wire:click="selectAccount({{ $item->id }})"
                                    @class([
                                        'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left hover:bg-accent-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent',
                                        'bg-accent-50 ring-1 ring-accent' => $item->id === $selected?->id,
                                    ])
                                    @if ($item->id === $selected?->id) aria-current="true" @endif>
                                <span class="min-w-0">
                                    <span @class(['block truncate font-medium', 'text-ink' => $item->is_active, 'text-mute' => ! $item->is_active])>{{ $item->name }}</span>
                                    <span class="block text-xs text-mute">{{ $item->kind->label() }}@unless ($item->is_active) · Inactiva @endunless</span>
                                </span>
                                <span @class(['shrink-0 tabular-nums font-semibold', 'text-danger' => $balance->isNegative(), 'text-ink' => ! $balance->isNegative()])
                                      data-testid="saldo-{{ $item->id }}">{{ \App\Support\MoneyFormatter::format($balance) }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card overflow-hidden nav:col-span-2" aria-labelledby="movimientos-titulo">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
                <h2 id="movimientos-titulo" class="text-sm font-semibold text-ink">{{ $selected ? $selected->name : 'Movimientos' }}</h2>
                @if ($selected && $canWrite)
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($selected->is_active)
                            <span class="inline-flex items-center rounded-full bg-line px-2.5 py-0.5 text-xs font-semibold text-ink-2">Inactiva</span>
                        @endunless
                        <button type="button" class="btn-ghost text-sm" wire:click="toggleActive" data-testid="activar-cuenta">{{ $selected->is_active ? 'Desactivar' : 'Reactivar' }}</button>
                        @if ($entries->isEmpty())
                            <button type="button" class="btn-ghost text-sm text-danger" wire:click="deleteAccount" wire:confirm="¿Eliminar la cuenta «{{ $selected->name }}»? Solo se puede porque aún no tiene movimientos." data-testid="eliminar-cuenta">Eliminar</button>
                        @endif
                    </div>
                @endif
            </div>
            @error('delete.form')<p class="field-error px-4 pt-3" role="alert">{{ $message }}</p>@enderror

            @if ($selected)
                <p class="border-b border-line px-4 py-2 text-xs text-mute">
                    Saldo inicial {{ \App\Support\MoneyFormatter::format($selected->opening_balance) }} · Saldo actual
                    <span @class(['font-semibold tabular-nums', 'text-danger' => ($balances[$selected->id] ?? $selected->opening_balance)->isNegative(), 'text-ink' => ! ($balances[$selected->id] ?? $selected->opening_balance)->isNegative()])>{{ \App\Support\MoneyFormatter::format($balances[$selected->id] ?? $selected->opening_balance) }}</span>
                </p>
            @endif

            @if ($entries->isEmpty())
                <x-empty-state icon="ph-bank" title="Aún no hay movimientos." />
            @else
                <ul class="divide-y divide-line text-sm" data-testid="movimientos">
                    @foreach ($entries as $entry)
                        <li class="flex items-start justify-between gap-3 px-4 py-2.5" wire:key="mov-{{ $entry->id }}">
                            <div class="min-w-0">
                                <p class="text-ink"><span class="tabular-nums text-mute">{{ \App\Support\ClinicClock::toLocal($entry->at)->format('d/m/Y H:i') }}</span> · {{ $entry->kind->label() }}</p>
                                @if ($entry->memo || $entry->creator)
                                    <p class="truncate text-xs text-mute">{{ collect([$entry->memo, $entry->creator?->name])->filter()->implode(' · ') }}</p>
                                @endif
                            </div>
                            <span @class(['shrink-0 tabular-nums font-semibold', 'text-danger' => $entry->kind->isOutflow(), 'text-ink' => ! $entry->kind->isOutflow()])>{{ $entry->kind->isOutflow() ? '−' : '' }}{{ \App\Support\MoneyFormatter::format($entry->amount) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
