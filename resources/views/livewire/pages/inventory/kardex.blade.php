<?php

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public InventoryItem $item;

    public function mount(InventoryItem $item): void
    {
        abort_unless(auth()->user()?->can('inventory.view'), 403);
        // El scope de clínica ya filtra el binding; esta comprobación es defensa extra.
        abort_unless((int) $item->clinic_id === (int) auth()->user()->clinic_id, 404);
        $this->item = $item;
    }

    public function with(): array
    {
        return [
            'movements' => InventoryMovement::query()
                ->with('user:id,name')
                ->where('inventory_item_id', $this->item->id)
                ->orderByDesc('id')
                ->paginate(25),
        ];
    }
}; ?>

@php
    $fmt = fn ($v) => rtrim(rtrim((string) $v, '0'), '.') ?: '0';
@endphp

<div>
    <x-page-header :title="'Kardex: '.$item->name" :subtitle="'Stock actual: '.$fmt($item->stock).' '.$item->unit.' · Mínimo: '.$fmt($item->min_stock)" back="{{ route('inventory.index') }}" />

    @if ($movements->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-list-checks" title="Sin movimientos todavía">
                Las entradas, salidas y ajustes de este insumo aparecerán aquí.
            </x-empty-state>
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <caption class="sr-only">Movimientos de {{ $item->name }}</caption>
                <thead class="text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium">Fecha</th>
                        <th scope="col" class="px-4 py-2 font-medium">Tipo</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Cantidad</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Stock</th>
                        <th scope="col" class="px-4 py-2 font-medium">Motivo</th>
                        <th scope="col" class="px-4 py-2 font-medium">Usuario</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr class="border-t border-line" wire:key="mov-{{ $movement->id }}">
                            <td class="px-4 py-2 tabular-nums text-ink-2">{{ $movement->created_at->timezone(config('clinic.timezone'))->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-2 text-ink">{{ $movement->type->label() }}</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ str_starts_with((string) $movement->quantity, '-') ? 'text-danger' : 'text-ok' }}">
                                {{ str_starts_with((string) $movement->quantity, '-') ? '' : '+' }}{{ $fmt($movement->quantity) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums text-ink">{{ $fmt($movement->stock_after) }}</td>
                            <td class="px-4 py-2 text-ink-2">{{ $movement->reason ?? '—' }}</td>
                            <td class="px-4 py-2 text-ink-2">{{ $movement->user?->name ?? 'Sistema' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $movements->links() }}</div>
    @endif
</div>
