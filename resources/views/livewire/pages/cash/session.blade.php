<?php

use App\Enums\PaymentMethod;
use App\Exceptions\DomainRuleException;
use App\Models\CashSession;
use App\Models\Room;
use App\Services\CashSessionService;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $room_id = null;

    public string $opening_amount = '0.00';

    public string $counted_cash = '';

    public string $close_notes = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('cash.open_close'), 403);

        $this->room_id = Room::query()->where('is_active', true)->orderBy('sort_order')->value('id');
    }

    public function openSession(CashSessionService $cashSessions): void
    {
        abort_unless(auth()->user()?->can('cash.open_close'), 403);

        try {
            $room = Room::query()->findOrFail($this->room_id);
            $cashSessions->open($room, $this->opening_amount);
            session()->flash('status', 'Caja abierta.');
        } catch (DomainRuleException $exception) {
            $this->addError('form', $exception->getMessage());
        }
    }

    public function closeSession(int $sessionId, CashSessionService $cashSessions): void
    {
        $session = CashSession::query()->findOrFail($sessionId);

        abort_unless(auth()->user()?->can('close', $session), 403);

        try {
            $cashSessions->close($session, $this->counted_cash, $this->close_notes);
            $this->counted_cash = '';
            $this->close_notes = '';
            session()->flash('status', 'Caja cerrada.');
        } catch (DomainRuleException $exception) {
            $this->addError('form', $exception->getMessage());
        }
    }

    public function with(CashSessionService $cashSessions): array
    {
        $user = auth()->user();
        $rooms = Room::query()->where('is_active', true)->orderBy('sort_order')->get();

        $openSessions = CashSession::query()
            ->with(['room', 'payments'])
            ->where('opened_by', $user?->id)
            ->where('status', \App\Enums\CashSessionStatus::Open)
            ->get();

        return [
            'rooms' => $rooms,
            'openSessions' => $openSessions,
            'cashSessions' => $cashSessions,
            'methodLabels' => PaymentMethod::cases(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Caja" subtitle="Apertura y cierre por usuario y sillón" :back="route('dashboard')" />

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900" role="status">{{ session('status') }}</div>
    @endif

    @error('form')
        <div class="mb-4 rounded-lg border border-danger/30 bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</div>
    @enderror

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Abrir caja</h2>
            <form wire:submit="openSession" class="space-y-3">
                <div>
                    <label class="label" for="open_room">Sillón</label>
                    <select id="open_room" wire:model="room_id" class="input w-full">
                        @foreach ($rooms as $room)
                            <option value="{{ $room->id }}">{{ $room->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="opening_amount">Efectivo inicial (S/)</label>
                    <input id="opening_amount" type="number" step="0.01" min="0" wire:model="opening_amount" class="input w-full" />
                </div>
                <button type="submit" class="btn-primary">Abrir caja</button>
            </form>
        </section>

        <section class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Sesiones abiertas</h2>
            @forelse ($openSessions as $session)
                <div class="mb-4 rounded border border-line p-4 text-sm" wire:key="session-{{ $session->id }}">
                    <p class="font-semibold">{{ $session->room->name }}</p>
                    <p class="text-mute">Apertura {{ \App\Support\ClinicClock::toLocal($session->opened_at)->format('d/m/Y H:i') }}</p>
                    <p>Efectivo esperado: <strong>{{ MoneyFormatter::format($cashSessions->expectedCash($session)) }}</strong></p>
                    <dl class="mt-2 grid grid-cols-2 gap-1">
                        @foreach ($cashSessions->totalsByMethod($session) as $method => $total)
                            @if ((float) $total > 0)
                                <dt class="text-mute">{{ \App\Enums\PaymentMethod::from($method)->label() }}</dt>
                                <dd>{{ MoneyFormatter::format($total) }}</dd>
                            @endif
                        @endforeach
                    </dl>
                    <form wire:submit="closeSession({{ $session->id }})" class="mt-3 space-y-2">
                        <div>
                            <label class="label">Efectivo contado (S/)</label>
                            <input type="number" step="0.01" wire:model="counted_cash" class="input w-full" required />
                        </div>
                        <div>
                            <label class="label">Notas de cierre</label>
                            <textarea wire:model="close_notes" class="input w-full" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn-outline">Cerrar caja</button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-mute">No tienes cajas abiertas.</p>
            @endforelse
        </section>
    </div>
</div>
