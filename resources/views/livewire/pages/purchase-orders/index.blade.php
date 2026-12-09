<?php

use App\Enums\PurchaseOrderStatus;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiptLine;
use App\Services\PurchaseOrderService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'estado', history: true)]
    public string $status = '';

    #[Url(as: 'proveedor', history: true)]
    public string $supplier = '';

    public bool $showCreate = false;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Url(as: 'orden', history: true)]
    public ?int $selectedId = null;

    /** @var array{expected_date: string, notes: string} */
    public array $edit = ['expected_date' => '', 'notes' => ''];

    public bool $showReceive = false;

    /** @var array<int, array{good: string, rejected: string}> por id de línea */
    public array $receive = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('purchase_orders.view'), 403);
        $this->resetForm();

        if ($this->selectedId !== null) {
            $this->openOrder($this->selectedId, app(\App\Services\PurchaseOrderService::class));
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'supplier'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('purchase_orders.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = [
            'supplier_id' => '',
            'expected_date' => '',
            'notes' => '',
            'lines' => [['inventory_item_id' => '', 'quantity_ordered' => '1', 'unit_price' => '']],
        ];
    }

    /** @param  array<string, array<int, string>>  $errors */
    private function showErrors(array $errors, string $prefix = ''): void
    {
        $this->setErrorBag(collect($errors)->mapWithKeys(fn (array $m, string $k) => [$prefix.$k => $m])->all());
    }

    // --- Alta ---------------------------------------------------------------

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->resetErrorBag();
        $this->selectedId = null;
        $this->showCreate = true;
    }

    public function cancelCreate(): void
    {
        $this->showCreate = false;
        $this->resetErrorBag();
        $this->resetForm();
    }

    public function addLine(): void
    {
        $this->form['lines'][] = ['inventory_item_id' => '', 'quantity_ordered' => '1', 'unit_price' => ''];
    }

    public function removeLine(int $index): void
    {
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);

        if ($this->form['lines'] === []) {
            $this->addLine();
        }
    }

    public function create(PurchaseOrderService $orders): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        // Como la referencia: se ignoran las filas sin artículo o con cantidad vacía.
        $data = $this->form;
        $data['lines'] = array_values(array_filter(
            $this->form['lines'],
            fn (array $l): bool => $l['inventory_item_id'] !== '' && trim((string) $l['quantity_ordered']) !== '',
        ));

        if ($data['lines'] === []) {
            $this->addError('form.lines', 'Añade al menos una línea con artículo y cantidad.');

            return;
        }

        try {
            $order = $orders->create($data, auth()->id());
        } catch (ValidationException $e) {
            $this->showErrors($e->errors(), 'form.');

            return;
        }

        $this->cancelCreate();
        $this->openOrder($order->id, $orders);
        session()->flash('status', 'Orden '.\App\Services\PurchaseOrderService::number($order).' creada en borrador.');
    }

    // --- Detalle ------------------------------------------------------------

    public function openOrder(int $id, PurchaseOrderService $orders): void
    {
        $order = $orders->find($id);
        $this->selectedId = $order->id;
        $this->showCreate = false;
        $this->showReceive = false;
        $this->edit = [
            'expected_date' => $order->expected_date?->format('Y-m-d') ?? '',
            'notes' => (string) $order->notes,
        ];
        $this->resetErrorBag();
    }

    public function closeOrder(): void
    {
        $this->selectedId = null;
        $this->showReceive = false;
        $this->resetErrorBag();
    }

    public function saveDetails(PurchaseOrderService $orders): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            $orders->update($orders->find((int) $this->selectedId), $this->edit);
        } catch (ValidationException $e) {
            $this->showErrors($e->errors(), 'edit.');

            return;
        }

        session()->flash('status', 'Datos de la orden guardados.');
    }

    public function transition(string $to, PurchaseOrderService $orders): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            $order = $orders->transition($orders->find((int) $this->selectedId), $to);
        } catch (ValidationException $e) {
            $this->showErrors($e->errors());

            return;
        }

        session()->flash('status', 'Estado actualizado: '.$order->status->label().'.');
    }

    // --- Recepción ----------------------------------------------------------

    public function openReceive(int $id, PurchaseOrderService $orders): void
    {
        $this->authorizeManage();

        if ($this->selectedId !== $id) {
            $this->openOrder($id, $orders);
        }

        $order = $orders->find($id);
        $this->receive = [];
        foreach ($order->lines as $line) {
            $this->receive[$line->id] = ['good' => '', 'rejected' => ''];
        }
        $this->resetErrorBag();
        $this->showReceive = true;
    }

    public function cancelReceive(): void
    {
        $this->showReceive = false;
        $this->receive = [];
        $this->resetErrorBag();
    }

    public function submitReceive(PurchaseOrderService $orders): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        $entries = [];
        foreach ($this->receive as $lineId => $qty) {
            foreach ([\App\Models\PurchaseReceiptLine::QUALITY_GOOD => $qty['good'], \App\Models\PurchaseReceiptLine::QUALITY_REJECTED => $qty['rejected']] as $quality => $value) {
                $value = trim((string) $value);
                if ($value !== '' && is_numeric($value) && (float) $value > 0) {
                    $entries[] = ['purchase_order_line_id' => (int) $lineId, 'quantity_received' => $value, 'quality' => $quality];
                } elseif ($value !== '' && ! (is_numeric($value) && (float) $value === 0.0)) {
                    $this->addError('receive', 'Revisa las cantidades: deben ser números mayores que cero.');

                    return;
                }
            }
        }

        if ($entries === []) {
            $this->addError('receive', 'Escribe al menos una cantidad recibida.');

            return;
        }

        try {
            $order = $orders->find((int) $this->selectedId);
            $orders->receive($order, $entries, auth()->id());
        } catch (ValidationException $e) {
            $this->addError('receive', collect($e->errors())->flatten()->first() ?? 'No se pudo registrar la entrega.');

            return;
        }

        $this->cancelReceive();
        $fresh = $orders->find((int) $this->selectedId);
        session()->flash('status', $fresh->status === \App\Enums\PurchaseOrderStatus::Received
            ? 'Entrega registrada. La orden quedó recibida por completo y el stock se actualizó.'
            : 'Entrega registrada. El stock se actualizó con las unidades buenas.');
    }

    public function with(PurchaseOrderService $orders): array
    {
        $user = auth()->user();
        $status = \App\Enums\PurchaseOrderStatus::tryFrom($this->status);
        $supplierId = ctype_digit($this->supplier) ? (int) $this->supplier : null;

        $selected = null;
        if ($this->selectedId !== null) {
            $selected = PurchaseOrder::query()->with(['supplier', 'lines.item', 'receipts.lines.orderLine.item', 'receipts.receiver', 'creator'])->find($this->selectedId);
        }

        return [
            'orders' => $orders->list($status, $supplierId),
            'statuses' => \App\Enums\PurchaseOrderStatus::cases(),
            'suppliers' => $orders->supplierOptions(),
            'items' => $this->showCreate ? InventoryItem::query()->active()->orderBy('name')->get(['id', 'name', 'unit']) : collect(),
            'selected' => $selected,
            'canManage' => (bool) $user?->can('purchase_orders.manage'),
            'canReorder' => (bool) $user?->can('inventory_reorder.view'),
            'hasFilters' => $status !== null || $supplierId !== null,
        ];
    }
}; ?>

<div>
    <x-page-header title="Pedidos de compra" subtitle="Órdenes a proveedores: se crean en borrador, se envían, se confirman y, al recibir la mercadería en buen estado, suman stock.">
        <x-slot:actions>
            @if ($canReorder)
                <a href="{{ route('purchase-orders.reorder') }}" class="btn-ghost" wire:navigate data-testid="ver-reposicion">Sugerencias de reposición</a>
            @endif
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nueva-orden">Nueva orden</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @error('status')
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror
    @error('order')
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    {{-- Alta ------------------------------------------------------------------ --}}
    @if ($canManage && $showCreate)
        <form wire:submit="create" class="card mb-4 grid gap-3 p-4" aria-label="Nueva orden de compra" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-ink">Nueva orden de compra</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelCreate">Cancelar</button>
            </div>

            @if ($suppliers->isEmpty())
                <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink-2">
                    Aún no hay proveedores activos. Regístralos primero en <a href="{{ route('suppliers.index') }}" class="font-medium text-accent hover:underline" wire:navigate>Proveedores</a>.
                </p>
            @endif

            <div class="grid gap-3 sm:grid-cols-2 nav:grid-cols-4">
                <div class="sm:col-span-2">
                    <x-select name="form.supplier_id" label="Proveedor" wire:model="form.supplier_id" placeholder="Elige el proveedor" data-testid="orden-proveedor">
                        @foreach ($suppliers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                        @endforeach
                    </x-select>
                </div>
                <x-date name="form.expected_date" label="Fecha prevista" wire:model="form.expected_date" />
                <div class="sm:col-span-2 nav:col-span-4">
                    <x-input name="form.notes" label="Notas" hint="Opcional." wire:model="form.notes" />
                </div>
            </div>

            <div>
                <p class="field-label">Líneas</p>
                <div class="grid gap-2">
                    @foreach ($form['lines'] as $i => $line)
                        <div class="grid gap-2 sm:grid-cols-12 sm:items-end" wire:key="line-{{ $i }}">
                            <div class="sm:col-span-6">
                                <x-select name="form.lines.{{ $i }}.inventory_item_id" label="Artículo" wire:model="form.lines.{{ $i }}.inventory_item_id" placeholder="Elige el artículo">
                                    @foreach ($items as $item)
                                        <option value="{{ $item->id }}">{{ $item->name }} ({{ $item->unit }})</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input name="form.lines.{{ $i }}.quantity_ordered" label="Cantidad" type="number" min="0" step="1" inputmode="decimal" wire:model="form.lines.{{ $i }}.quantity_ordered" />
                            </div>
                            <div class="sm:col-span-3">
                                <x-money name="form.lines.{{ $i }}.unit_price" label="Precio unitario" wire:model="form.lines.{{ $i }}.unit_price" />
                            </div>
                            <div class="sm:col-span-1 sm:pb-1">
                                <button type="button" class="btn-ghost w-full text-sm" wire:click="removeLine({{ $i }})" aria-label="Quitar línea {{ $i + 1 }}">Quitar</button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <x-field-error name="form.lines" id="form-lines-error" />
                <button type="button" class="btn-ghost mt-2 text-sm" wire:click="addLine">+ Añadir línea</button>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary" data-testid="guardar-orden">Crear borrador</button>
            </div>
        </form>
    @endif

    {{-- Detalle ---------------------------------------------------------------- --}}
    @if ($selected)
        @php($pdfUrl = route('purchase-orders.pdf', $selected))
        <section class="card mb-4 p-4" aria-label="Detalle de la orden {{ \App\Services\PurchaseOrderService::number($selected) }}" data-testid="detalle-orden">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="text-sm font-semibold text-ink">
                        {{ \App\Services\PurchaseOrderService::number($selected) }} · {{ $selected->supplier->name ?? '—' }}
                        <x-badge-status :status="$selected->status" class="ml-1" />
                    </p>
                    <p class="text-xs text-mute">
                        Creada el {{ \App\Services\PurchaseOrderService::createdLocal($selected) }}@if ($selected->creator) por {{ $selected->creator->name }}@endif
                        @if ($selected->received_at) · Recibida el {{ \App\Support\ClinicClock::toLocal($selected->received_at)->format('d/m/Y') }}@endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-1">
                    <a href="{{ $pdfUrl }}" class="btn-ghost text-sm" data-testid="orden-pdf">PDF</a>
                    @if ($canManage && $selected->status->isReceivable())
                        <button type="button" class="btn-primary text-sm" wire:click="openReceive({{ $selected->id }})" data-testid="recibir-orden">Recibir entrega</button>
                    @endif
                    <button type="button" class="btn-ghost text-sm" wire:click="closeOrder">Cerrar</button>
                </div>
            </div>

            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <caption class="sr-only">Líneas de la orden</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-medium">Artículo</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Pedido</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Recibido</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Precio</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">Importe</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($selected->lines as $line)
                            <tr class="border-t border-line" wire:key="detail-line-{{ $line->id }}">
                                <td class="px-3 py-2 text-ink">{{ $line->item->name ?? '—' }} <span class="text-xs text-mute">{{ $line->item->unit ?? '' }}</span></td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $line->quantity_ordered }}</td>
                                <td class="px-3 py-2 text-right tabular-nums {{ $line->isFulfilled() ? 'text-ok' : '' }}">{{ $line->quantity_received }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $line->unit_price !== null ? \App\Support\MoneyFormatter::format($line->unit_price) : '—' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($line->lineTotal()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-line">
                            <th scope="row" colspan="4" class="px-3 py-2 text-right text-sm font-semibold text-ink">Total</th>
                            <td class="px-3 py-2 text-right font-semibold tabular-nums text-ink" data-testid="orden-total">{{ \App\Support\MoneyFormatter::format($selected->total()) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Recepción --}}
            @if ($canManage && $showReceive && $selected->status->isReceivable())
                <form wire:submit="submitReceive" class="mt-4 rounded-lg border border-line p-4" aria-label="Recibir entrega" novalidate>
                    <p class="text-sm font-semibold text-ink">Recibir entrega</p>
                    <p class="mb-3 text-xs text-mute">Anota lo que llegó. Las unidades en buen estado entran al inventario y cuentan como recibidas; las rechazadas solo quedan registradas y la línea sigue pendiente hasta que el proveedor las reponga.</p>
                    <div class="grid gap-2">
                        @foreach ($selected->lines as $line)
                            <div class="grid gap-2 sm:grid-cols-12 sm:items-end" wire:key="receive-{{ $line->id }}">
                                <div class="sm:col-span-6">
                                    <p class="text-sm text-ink">{{ $line->item->name ?? '—' }}</p>
                                    <p class="text-xs text-mute">Pendiente: {{ $line->pending() }}</p>
                                </div>
                                <div class="sm:col-span-3">
                                    <x-input name="receive.{{ $line->id }}.good" label="Buenas" type="number" min="0" step="1" inputmode="decimal" wire:model="receive.{{ $line->id }}.good" :disabled="$line->isFulfilled()" />
                                </div>
                                <div class="sm:col-span-3">
                                    <x-input name="receive.{{ $line->id }}.rejected" label="Rechazadas" type="number" min="0" step="1" inputmode="decimal" wire:model="receive.{{ $line->id }}.rejected" :disabled="$line->isFulfilled()" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @error('receive')
                        <p class="mt-3 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
                    @enderror
                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" class="btn-ghost text-sm" wire:click="cancelReceive">Cancelar</button>
                        <button type="submit" class="btn-primary text-sm" data-testid="confirmar-recepcion">Registrar entrega</button>
                    </div>
                </form>
            @endif

            {{-- Datos editables y estado --}}
            @if ($canManage)
                <div class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end">
                    @if ($selected->status !== \App\Enums\PurchaseOrderStatus::Received)
                        <x-date name="edit.expected_date" label="Fecha prevista" wire:model="edit.expected_date" />
                        <div class="sm:col-span-1 nav:col-span-2">
                            <x-input name="edit.notes" label="Notas" wire:model="edit.notes" />
                        </div>
                        <div class="flex items-end">
                            <button type="button" class="btn-ghost w-full text-sm" wire:click="saveDetails">Guardar datos</button>
                        </div>
                    @endif
                    @if ($selected->status->allowedTransitions() !== [])
                        <div class="flex flex-wrap gap-2 sm:col-span-2 nav:col-span-4">
                            @foreach ($selected->status->allowedTransitions() as $next)
                                <button type="button" class="btn-ghost text-sm {{ $next === \App\Enums\PurchaseOrderStatus::Cancelled ? 'text-danger' : '' }}"
                                        wire:click="transition('{{ $next->value }}')"
                                        @if ($next === \App\Enums\PurchaseOrderStatus::Cancelled) wire:confirm="¿Cancelar esta orden? Ya no se podrá recibir." @endif
                                        data-testid="pasar-{{ $next->value }}">{{ $next->actionLabel() }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @elseif (filled($selected->notes))
                <p class="mt-3 text-sm text-ink-2">{{ $selected->notes }}</p>
            @endif

            {{-- Historial de recepciones --}}
            @if ($selected->receipts->isNotEmpty())
                <div class="mt-4 border-t border-line pt-4">
                    <p class="mb-2 text-sm font-semibold text-ink">Recepciones</p>
                    <ul class="grid gap-2 text-sm">
                        @foreach ($selected->receipts as $receipt)
                            <li class="rounded-lg border border-line px-3 py-2" wire:key="receipt-{{ $receipt->id }}">
                                <p class="text-xs text-mute">{{ \App\Support\ClinicClock::toLocal($receipt->received_at)->format('d/m/Y H:i') }}@if ($receipt->receiver) · {{ $receipt->receiver->name }}@endif</p>
                                <p class="text-ink">
                                    @foreach ($receipt->lines as $rl)
                                        <span class="mr-3 whitespace-nowrap">{{ $rl->orderLine->item->name ?? '—' }}: {{ $rl->quantity_received }}
                                            <span class="{{ $rl->quality === \App\Models\PurchaseReceiptLine::QUALITY_GOOD ? 'text-ok' : 'text-danger' }}">{{ mb_strtolower($rl->qualityLabel()) }}</span></span>
                                    @endforeach
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    {{-- Filtros ---------------------------------------------------------------- --}}
    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar órdenes" novalidate>
        <x-select name="status" label="Estado" wire:model.live="status" :placeholder="null">
            <option value="">Todos los estados</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}">{{ $s->label() }}</option>
            @endforeach
        </x-select>
        <x-select name="supplier" label="Proveedor" wire:model.live="supplier" :placeholder="null">
            <option value="">Todos los proveedores</option>
            @foreach ($suppliers as $s)
                <option value="{{ $s->id }}">{{ $s->name }}</option>
            @endforeach
        </x-select>
        <div class="flex items-center pb-1">
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('status', ''); $set('supplier', '')">Limpiar filtros</button>
            @endif
        </div>
    </form>

    {{-- Listado ---------------------------------------------------------------- --}}
    @if ($orders->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-clipboard-text" title="No hay órdenes de compra con estos filtros">
                @if ($canManage)
                    Crea una con «Nueva orden» o genera borradores desde las sugerencias de reposición.
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card relative mb-4 overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <caption class="sr-only">Órdenes de compra</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Orden</th>
                        <th scope="col" class="px-4 py-3 font-medium">Proveedor</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Líneas</th>
                        <th scope="col" class="px-4 py-3 font-medium">Fecha prevista</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr class="border-t border-line {{ $selectedId === $order->id ? 'bg-accent-50' : '' }}" wire:key="order-{{ $order->id }}">
                            <td class="px-4 py-3">
                                <button type="button" class="font-medium text-accent hover:underline" wire:click="openOrder({{ $order->id }})">{{ \App\Services\PurchaseOrderService::number($order) }}</button>
                                <p class="text-xs text-mute">{{ \App\Services\PurchaseOrderService::createdLocal($order) }}</p>
                            </td>
                            <td class="px-4 py-3 text-ink">{{ $order->supplier->name ?? '—' }}</td>
                            <td class="px-4 py-3"><x-badge-status :status="$order->status" /></td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $order->lines_count }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $order->expected_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($order->total()) }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <a href="{{ route('purchase-orders.pdf', $order) }}" class="btn-ghost text-sm">PDF</a>
                                    @if ($canManage && $order->status->isReceivable())
                                        <button type="button" class="btn-ghost text-sm" wire:click="openReceive({{ $order->id }})">Recibir</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $orders->links() }}</div>
    @endif
</div>
