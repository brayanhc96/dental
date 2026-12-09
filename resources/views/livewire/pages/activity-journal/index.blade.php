<?php

use App\Models\Patient;
use App\Models\User;
use App\Services\ActivityJournalService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'evento')]
    public string $eventType = '';

    #[Url(as: 'autor')]
    public string $actorId = '';

    #[Url(as: 'paciente')]
    public string $patientId = '';

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('activity_journal.read'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['eventType', 'actorId', 'patientId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function filterPatient(int $patientId): void
    {
        $this->patientId = (string) $patientId;
        $this->resetPage();
    }

    public function clearPatient(): void
    {
        $this->patientId = '';
        $this->resetPage();
    }

    public function with(ActivityJournalService $journal): array
    {
        $rules = [];
        if ($this->from !== '') {
            $rules['from'] = ['date_format:Y-m-d'];
        }
        if ($this->to !== '') {
            $rules['to'] = ['date_format:Y-m-d'];
        }
        if ($rules !== []) {
            $this->validate($rules);
        }

        return [
            'entries' => $journal->list([
                'event_type' => $this->eventType,
                'actor_id' => $this->actorId,
                'patient_id' => ctype_digit($this->patientId) ? $this->patientId : '',
                'date_from' => $this->from,
                'date_to' => $this->to,
            ], 20),
            'people' => User::query()->orderBy('name')->get(['id', 'name']),
            'eventLabels' => ActivityJournalService::EVENT_LABELS,
            'filteredPatient' => ctype_digit($this->patientId) ? Patient::query()->find((int) $this->patientId) : null,
        ];
    }
}; ?>

<div>
    <x-page-header title="Registro de actividad" subtitle="Historial que no se edita ni se borra: quién hizo qué y cuándo, en hora de Lima." />

    <form class="mb-4 grid gap-3 sm:grid-cols-4" wire:submit.prevent>
        <x-select name="eventType" label="Tipo de evento" wire:model.live="eventType" data-testid="journal-event">
            @foreach ($eventLabels as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-select>
        <x-select name="actorId" label="Autor" wire:model.live="actorId">
            @foreach ($people as $person)
                <option value="{{ $person->id }}">{{ $person->name }}</option>
            @endforeach
        </x-select>
        <x-input name="from" label="Desde" type="date" wire:model.live="from" />
        <x-input name="to" label="Hasta" type="date" wire:model.live="to" />
    </form>

    @if ($filteredPatient)
        <div class="mb-4 flex items-center gap-2 text-sm">
            <span class="text-mute">Paciente:</span>
            <span class="font-medium text-ink">{{ $filteredPatient->full_name }}</span>
            <button type="button" wire:click="clearPatient" class="text-accent hover:underline">Quitar filtro</button>
        </div>
    @endif

    <p class="mb-2 text-sm text-mute" data-testid="journal-total">{{ $entries->total() }} {{ $entries->total() === 1 ? 'registro' : 'registros' }}</p>

    @if ($entries->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-scroll" title="Aún no hay actividad registrada" />
        </div>
    @else
        <div class="card relative overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Fecha</th>
                        <th class="px-4 py-3 font-medium">Evento</th>
                        <th class="px-4 py-3 font-medium">Autor</th>
                        <th class="px-4 py-3 font-medium">Paciente</th>
                        <th class="px-4 py-3 font-medium">Origen</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr class="border-b border-line align-top last:border-0" wire:key="journal-{{ $entry->id }}">
                            <td class="px-4 py-3 whitespace-nowrap">{{ fmt_datetime($entry->occurred_at) }}</td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ \App\Services\ActivityJournalService::label($entry->event_type) }}</span>
                                <details class="mt-1">
                                    <summary class="cursor-pointer text-xs text-accent">Ver detalles</summary>
                                    <pre class="mt-2 max-w-md overflow-x-auto rounded bg-bg p-2 font-mono text-xs text-ink">{{ json_encode($entry->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            </td>
                            <td class="px-4 py-3">{{ $entry->actor?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($entry->patient)
                                    <button type="button" wire:click="filterPatient({{ $entry->patient_id }})" class="text-left hover:text-accent">{{ $entry->patient->full_name }}</button>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-mute">{{ $entry->source_table }}{{ $entry->source_entity_id ? ' #'.$entry->source_entity_id : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</div>
