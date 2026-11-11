<?php

use App\Models\CalendarFeedToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** @return Collection<int, User> */
    #[Computed]
    public function professionals(): Collection
    {
        $user = auth()->user();
        $query = User::query()->orderBy('name');

        return $user->can('appointments.view_all')
            ? $query->get()
            : $query->whereKey($user->id)->get();
    }

    /** @return Collection<int, CalendarFeedToken> */
    #[Computed]
    public function tokens(): Collection
    {
        $user = auth()->user();

        return CalendarFeedToken::query()
            ->with('professional')
            ->when(! $user->can('appointments.view_all'), fn ($q) => $q->where('professional_id', $user->id))
            ->latest()
            ->get();
    }
}; ?>

<div>
    <x-page-header title="Calendarios externos" subtitle="Enlaces ICS por profesional para Google Calendar, Outlook o el celular.">
        <x-slot:actions>
            <a href="{{ route('appointments.index') }}" class="btn-secondary">Volver a la agenda</a>
        </x-slot:actions>
    </x-page-header>

    @if (session('feed_url'))
        <div class="card mb-4 p-4" role="status">
            <p class="font-medium">Copia el enlace ahora: no se vuelve a mostrar.</p>
            <input type="text" readonly value="{{ session('feed_url') }}" onfocus="this.select()"
                   class="mt-2 w-full rounded border border-line bg-card px-2 py-1 text-sm" aria-label="Enlace del calendario">
        </div>
    @endif
    @if (session('status'))
        <p class="mb-4 text-sm" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('appointments.feeds.store') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        @csrf
        <x-select name="professional_id" label="Profesional" class="min-w-[14rem]">
            @foreach ($this->professionals as $professional)
                <option value="{{ $professional->id }}">{{ $professional->name }}</option>
            @endforeach
        </x-select>
        <label class="text-sm">Etiqueta (opcional)
            <input type="text" name="label" maxlength="80" class="mt-1 block rounded border border-line bg-card px-2 py-1">
        </label>
        <button type="submit" class="btn-primary">Generar enlace</button>
    </form>

    <section class="card p-4">
        <ul class="divide-y divide-line">
            @forelse ($this->tokens as $token)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        {{ $token->professional?->name }}
                        @if ($token->label) <span class="text-mute">· {{ $token->label }}</span> @endif
                        <span class="text-xs text-mute">
                            {{ $token->isActive() ? 'Activo' : 'Revocado' }}
                            @if ($token->last_used_at) · último uso {{ $token->last_used_at->timezone('America/Lima')->format('d/m/Y H:i') }} @endif
                        </span>
                    </span>
                    @if ($token->isActive())
                        <form method="POST" action="{{ route('appointments.feeds.revoke', $token->id) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn-secondary">Revocar</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="py-2 text-mute">Aún no hay enlaces.</li>
            @endforelse
        </ul>
    </section>
</div>
