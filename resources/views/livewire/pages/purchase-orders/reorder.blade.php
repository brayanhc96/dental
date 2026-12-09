<?php

use App\Services\InventoryReorderService;
use App\Services\PurchaseOrderService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** @var list<string> ids de artículo elegidos */
    public array $selected = [];

    /** @var list<array{id: int, number: string, supplier: string, lines: int}> */
    public array $created = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('inventory_reorder.view'), 403);
    }

    public function toggleAll(): void
    {
        $ids = array_map(fn (array $s): string => (string) $s['inventory_item_id'], app(InventoryReorderService::class)->suggestions());
        $this->selected = count($this->selected) === count($ids) ? [] : $ids;
    }

    public function generate(InventoryReorderService $reorder): void
    {
        abort_unless(auth()->user()?->can('inventory_reorder.manage') && auth()->user()?->can('purchase_orders.manage'), 403);
        $this->resetErrorBag();

        try {
            $orders = $reorder->generateOrders(array_map('intval', $this->selected), auth()->id());
        } catch (ValidationException $e) {
            $this->addError('selection', collect($e->errors())->flatten()->first() ?? 'No se pudieron generar las órdenes.');

            return;
        }

        $this->created = array_map(fn ($o): array => [
            'id' => $o->id,
            'number' => \App\Services\PurchaseOrderService::number($o),
            'supplier' => (string) ($o->supplier->name ?? '—'),
            'lines' => $o->lines->count(),
        ], $orders);
        $this->selected = [];
    }

    public function dismissCreated(): void
    {
        $this->created = [];
    }

    public function with(InventoryReorderService $reorder): array
    {
        $user = auth()->user();

        return [
            'suggestions' => $reorder->suggestions(),
            'canManage' => (bool) ($user?->can('inventory_reorder.manage') && $user->can('purchase_orders.manage')),
            'canSeeOrders' => (bool) $user?->can('purchase_orders.view'),
            'lookback' => InventoryReorderService::LOOKBACK_DAYS,
            'cover' => InventoryReorderService::COVER_DAYS,
        ];
    }
}; ?>

<div>
    <x-page-header title="Sugerencias de reposición" subtitle="Qué conviene pedir según el consumo de los últimos {{ $lookback }} días, el plazo de entrega de cada proveedor y lo que ya está pedido.">
        <x-slot:actions>
            @if ($canSeeOrders)
                <a href="{{ route('purchase-orders.index') }}" class="btn-ghost" wire:navigate>Pedidos de compra</a>
            @endif
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="generate" @disabled($selected === []) data-testid="generar-borradores">Generar borradores ({{ count($selected) }})</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($created !== [])
        <div class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="borradores-creados">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <p class="font-semibold">Se creó un borrador por proveedor:</p>
                <button type="button" class="btn-ghost text-sm" wire:click="dismissCreated">Cerrar</button>
            </div>
            <ul class="mt-1 grid gap-1">
                @foreach ($created as $c)
                    <li>
                        <a href="{{ route('purchase-orders.index', ['orden' => $c['id']]) }}" class="font-medium text-accent hover:underline" wire:navigate>{{ $c['number'] }}</a>
                        · {{ $c['supplier'] }} · {{ $c['lines'] }} {{ $c['lines'] === 1 ? 'línea' : 'líneas' }}
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @error('selection')
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    @if ($suggestions === [])
        <div class="card mb-4">
            <x-empty-state icon="ph-arrows-clockwise" title="Nada que reponer por ahora">
                Un artículo aparece aquí cuando tuvo salidas en los últimos {{ $lookback }} días, tiene un proveedor vinculado en «Precios por insumo» y su stock más lo ya pedido quedó por debajo del punto de pedido.
            </x-empty-state>
        </div>
    @else
        <div class="card relative mb-4 overflow-x-auto">
            <table class="w-full min-w-[980px] text-left text-sm">
                <caption class="sr-only">Sugerencias de reposición</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        @if ($canManage)
                            <th scope="col" class="px-4 py-3">
                                <input type="checkbox" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent" wire:click="toggleAll" @checked(count($selected) === count($suggestions)) aria-label="Elegir todas">
                            </th>
                        @endif
                        <th scope="col" class="px-4 py-3 font-medium">Artículo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Consumo {{ $lookback }} d</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Diario</th>
                        <th scope="col" class="px-4 py-3 font-medium">Proveedor</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Plazo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Stock</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Pedido</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Punto</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Sugerido</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($suggestions as $s)
                        <tr class="border-t border-line" wire:key="sug-{{ $s['inventory_item_id'] }}">
                            @if ($canManage)
                                <td class="px-4 py-3">
                                    <input type="checkbox" value="{{ $s['inventory_item_id'] }}" wire:model.live="selected" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent" aria-label="Elegir {{ $s['item_name'] }}">
                                </td>
                            @endif
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $s['item_name'] }}</span>
                                <span class="text-xs text-mute">{{ $s['unit'] }}</span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['usage_90d'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['daily_usage'] }}</td>
                            <td class="px-4 py-3 text-ink">{{ $s['supplier_name'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['lead_time_days'] !== null ? $s['lead_time_days'].' '.($s['lead_time_days'] === 1 ? 'día' : 'días') : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['stock_quantity'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['on_order'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $s['reorder_point'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-ink">{{ $s['suggested_quantity'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mb-4 text-xs text-mute">Punto de pedido = el mayor entre el mínimo del artículo y lo que se consume durante el plazo de entrega. Lo sugerido completa hasta ese punto más {{ $cover }} días de consumo.</p>
    @endif
</div>
