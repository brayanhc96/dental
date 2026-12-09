<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockMovement;
use App\Models\SupplierItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sugerencias de reposición (réplica funcional DentalPin `inventory_reorder`). Sin tablas propias:
 * calcula al vuelo sobre el libro de movimientos, los precios por proveedor y las órdenes abiertas.
 *
 * Por cada artículo activo:
 * 1. consumo_90d = Σ(−delta) de los movimientos con delta < 0 de los últimos 90 días; sin consumo → se omite.
 * 2. Proveedor: vínculo activo con contacto activo; el preferido primero, si no el primero por nombre. Sin vínculo → se omite.
 * 3. Plazo = días de entrega del proveedor (vacío = 0).
 * 4. diario = consumo_90d / 90 (2 decimales, redondeo half-up).
 * 5. punto = máx(mínimo del artículo, techo(diario × plazo)).
 * 6. en_camino = Σ(pedido − recibido) en órdenes borrador/enviada/confirmada.
 * 7. Si stock + en_camino ≥ punto → se omite. Si no, sugerido = punto + techo(diario × 30) − (stock + en_camino).
 */
class InventoryReorderService
{
    public const LOOKBACK_DAYS = 90;

    public const COVER_DAYS = 30;

    public function __construct(private readonly PurchaseOrderService $orders) {}

    /**
     * @return list<array{inventory_item_id: int, item_name: string, unit: string, usage_90d: string, daily_usage: string, supplier_id: int, supplier_name: string, lead_time_days: int|null, unit_price: string|null, stock_quantity: string, on_order: string, reorder_point: string, suggested_quantity: string}>
     */
    public function suggestions(): array
    {
        $items = InventoryItem::query()->active()->get();

        if ($items->isEmpty()) {
            return [];
        }

        $usage = $this->usage90d();
        $onOrder = $this->onOrder();
        $sourcing = $this->sourcing($items->pluck('id')->all());

        $suggestions = [];

        foreach ($items as $item) {
            $used = BigDecimal::of($usage[$item->id] ?? '0');
            if (! $used->isPositive()) {
                continue;
            }

            $source = $sourcing[$item->id] ?? null;
            if ($source === null) {
                continue;
            }

            $leadTime = $source['lead_time_days'] ?? 0;
            $daily = $used->dividedBy(self::LOOKBACK_DAYS, 2, RoundingMode::HalfUp);
            $leadDemand = $daily->multipliedBy($leadTime)->toScale(0, RoundingMode::Ceiling);
            $min = BigDecimal::of((string) $item->min_quantity);
            $point = $min->isGreaterThan($leadDemand) ? $min : $leadDemand;
            $outstanding = BigDecimal::of($onOrder[$item->id] ?? '0');
            $available = BigDecimal::of((string) $item->stock_quantity)->plus($outstanding);

            if ($available->isGreaterThanOrEqualTo($point)) {
                continue;
            }

            $cover = $daily->multipliedBy(self::COVER_DAYS)->toScale(0, RoundingMode::Ceiling);
            $suggested = $point->plus($cover)->minus($available);

            $suggestions[] = [
                'inventory_item_id' => (int) $item->id,
                'item_name' => $item->name,
                'unit' => (string) $item->unit,
                'usage_90d' => (string) $used->toScale(2),
                'daily_usage' => (string) $daily,
                'supplier_id' => $source['supplier_id'],
                'supplier_name' => $source['supplier_name'],
                'lead_time_days' => $source['lead_time_days'],
                'unit_price' => $source['price'],
                'stock_quantity' => (string) BigDecimal::of((string) $item->stock_quantity)->toScale(2),
                'on_order' => (string) $outstanding->toScale(2),
                'reorder_point' => (string) $point->toScale(2),
                'suggested_quantity' => (string) $suggested->toScale(2),
            ];
        }

        usort($suggestions, fn (array $a, array $b): int => strcmp(mb_strtolower($a['item_name']), mb_strtolower($b['item_name'])));

        return $suggestions;
    }

    /**
     * Convierte las sugerencias elegidas en órdenes borrador, una por proveedor.
     *
     * @param  list<int>  $itemIds
     * @return list<PurchaseOrder>
     */
    public function generateOrders(array $itemIds, ?int $actorId = null): array
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        if ($itemIds === []) {
            throw ValidationException::withMessages(['selection' => 'Elige al menos una sugerencia.']);
        }

        $byItem = [];
        foreach ($this->suggestions() as $suggestion) {
            $byItem[$suggestion['inventory_item_id']] = $suggestion;
        }

        $missing = array_values(array_filter($itemIds, fn (int $id): bool => ! isset($byItem[$id])));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'selection' => 'Algún artículo elegido ya no tiene sugerencia de reposición. Actualiza la lista y vuelve a intentarlo.',
            ]);
        }

        $bySupplier = [];
        foreach ($itemIds as $id) {
            $bySupplier[$byItem[$id]['supplier_id']][] = $byItem[$id];
        }

        return DB::transaction(function () use ($bySupplier, $actorId): array {
            $created = [];

            foreach ($bySupplier as $supplierId => $entries) {
                $created[] = $this->orders->create([
                    'supplier_id' => $supplierId,
                    'notes' => 'Sugerencias de reposición',
                    'lines' => array_map(fn (array $e): array => [
                        'inventory_item_id' => $e['inventory_item_id'],
                        'quantity_ordered' => $e['suggested_quantity'],
                        'unit_price' => $e['unit_price'],
                    ], $entries),
                ], $actorId);
            }

            return $created;
        });
    }

    /** @return array<int, string> consumo por artículo en la ventana de 90 días */
    private function usage90d(): array
    {
        return StockMovement::query()
            ->where('delta', '<', 0)
            ->where('created_at', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->groupBy('inventory_item_id')
            ->selectRaw('inventory_item_id, SUM(-delta) AS used')
            ->pluck('used', 'inventory_item_id')
            ->map(fn ($v): string => (string) $v)
            ->all();
    }

    /** @return array<int, string> cantidad pendiente en órdenes abiertas por artículo */
    private function onOrder(): array
    {
        return PurchaseOrderLine::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
            ->whereIn('purchase_orders.status', array_map(fn (PurchaseOrderStatus $s): string => $s->value, PurchaseOrderStatus::open()))
            ->groupBy('purchase_order_lines.inventory_item_id')
            ->selectRaw('purchase_order_lines.inventory_item_id AS item_id, SUM(purchase_order_lines.quantity_ordered - purchase_order_lines.quantity_received) AS pending')
            ->pluck('pending', 'item_id')
            ->map(fn ($v): string => (string) $v)
            ->all();
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, array{supplier_id: int, supplier_name: string, lead_time_days: int|null, price: string|null}>
     */
    private function sourcing(array $itemIds): array
    {
        $rows = SupplierItem::query()->active()
            ->join('suppliers', 'suppliers.id', '=', 'supplier_items.supplier_id')
            ->join('contacts', 'contacts.id', '=', 'suppliers.id')
            ->where('contacts.is_active', true)
            ->whereIn('supplier_items.inventory_item_id', $itemIds)
            ->orderByDesc('suppliers.is_preferred')
            ->orderBy('contacts.name')
            ->orderBy('supplier_items.id')
            ->get([
                'supplier_items.inventory_item_id',
                'supplier_items.supplier_id',
                'supplier_items.price',
                'suppliers.lead_time_days',
                'contacts.name AS supplier_name',
            ]);

        $chosen = [];
        foreach ($rows as $row) {
            $itemId = (int) $row->inventory_item_id;
            if (isset($chosen[$itemId])) {
                continue;
            }

            $chosen[$itemId] = [
                'supplier_id' => (int) $row->supplier_id,
                'supplier_name' => (string) $row->getAttribute('supplier_name'),
                'lead_time_days' => $row->getAttribute('lead_time_days') === null ? null : (int) $row->getAttribute('lead_time_days'),
                'price' => $row->price === null ? null : (string) $row->price,
            ];
        }

        return $chosen;
    }
}
