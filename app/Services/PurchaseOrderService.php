<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementReason;
use App\Models\Contact;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Support\ClinicClock;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Órdenes de compra (réplica funcional DentalPin `purchase_orders`).
 *
 * - Se crean en «borrador» con al menos una línea; un artículo no se repite en la misma orden.
 * - Cambios de estado explícitos según {@see PurchaseOrderStatus::allowedTransitions()}; «recibida» solo
 *   llega cuando una recepción completa todas las líneas.
 * - Recepción por lotes (entregas parciales) en una sola transacción: solo las unidades «buenas» suman
 *   stock (vía {@see InventoryService::applyMovement()}, motivo `purchase_receipt`) y cuentan como
 *   recibidas; las rechazadas se registran y la línea sigue abierta.
 * - Fecha prevista y notas se pueden editar salvo en una orden ya recibida.
 */
class PurchaseOrderService
{
    public const REFERENCE_RECEIPT = 'purchase_receipt';

    public function __construct(private readonly InventoryService $inventory) {}

    public function find(int $id): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->with(['supplier', 'lines.item', 'receipts.lines.orderLine.item', 'receipts.receiver', 'creator'])
            ->findOrFail($id);
    }

    /**
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    public function list(?PurchaseOrderStatus $status = null, ?int $supplierId = null, int $perPage = 20): LengthAwarePaginator
    {
        return PurchaseOrder::query()
            ->with(['supplier', 'lines'])
            ->withCount('lines')
            ->when($status !== null, fn ($q) => $q->where('status', $status?->value))
            ->when($supplierId !== null, fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Proveedores elegibles: contactos activos de tipo «Proveedor» de la clínica.
     *
     * @return Collection<int, Contact>
     */
    public function supplierOptions(): Collection
    {
        return Contact::query()->active()
            ->where('contact_type', ContactType::Supplier->value)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>  $data  supplier_id, expected_date, notes, lines[{inventory_item_id, quantity_ordered, unit_price}]
     */
    public function create(array $data, ?int $actorId = null): PurchaseOrder
    {
        $valid = Validator::make($data, [
            'supplier_id' => ['required', 'integer'],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.inventory_item_id' => ['required', 'integer'],
            'lines.*.quantity_ordered' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ], [
            'supplier_id.required' => 'Elige el proveedor.',
            'supplier_id.integer' => 'Elige el proveedor.',
            'expected_date.date_format' => 'La fecha prevista no es válida.',
            'notes.max' => 'Las notas no pueden pasar de 2000 caracteres.',
            'lines.required' => 'Añade al menos una línea.',
            'lines.min' => 'Añade al menos una línea.',
            'lines.*.inventory_item_id.required' => 'Elige el artículo de cada línea.',
            'lines.*.inventory_item_id.integer' => 'Elige el artículo de cada línea.',
            'lines.*.quantity_ordered.required' => 'Indica la cantidad de cada línea.',
            'lines.*.quantity_ordered.numeric' => 'La cantidad debe ser un número.',
            'lines.*.quantity_ordered.decimal' => 'La cantidad admite hasta 2 decimales.',
            'lines.*.quantity_ordered.gt' => 'La cantidad debe ser mayor que cero.',
            'lines.*.quantity_ordered.max' => 'La cantidad es demasiado grande.',
            'lines.*.unit_price.numeric' => 'El precio debe ser un número.',
            'lines.*.unit_price.decimal' => 'El precio admite hasta 2 decimales.',
            'lines.*.unit_price.min' => 'El precio no puede ser negativo.',
            'lines.*.unit_price.max' => 'El precio es demasiado grande.',
        ])->validate();

        $supplierId = (int) $valid['supplier_id'];
        $isSupplier = Contact::query()->whereKey($supplierId)
            ->where('contact_type', ContactType::Supplier->value)->exists();

        if (! $isSupplier) {
            throw ValidationException::withMessages(['supplier_id' => 'El proveedor elegido no existe en este consultorio.']);
        }

        /** @var list<array<string, mixed>> $lines */
        $lines = array_values($valid['lines']);
        $itemIds = array_map(fn (array $line): int => (int) $line['inventory_item_id'], $lines);

        if (count(array_unique($itemIds)) !== count($itemIds)) {
            throw ValidationException::withMessages(['lines' => 'Un artículo no puede repetirse en la misma orden.']);
        }

        $found = InventoryItem::query()->whereKey($itemIds)->count();
        if ($found !== count($itemIds)) {
            throw ValidationException::withMessages(['lines' => 'Algún artículo no existe en el inventario de este consultorio.']);
        }

        return DB::transaction(function () use ($valid, $supplierId, $lines, $actorId): PurchaseOrder {
            $order = new PurchaseOrder([
                'supplier_id' => $supplierId,
                'status' => PurchaseOrderStatus::Draft,
                'expected_date' => filled($valid['expected_date'] ?? null) ? $valid['expected_date'] : null,
                'notes' => filled($valid['notes'] ?? null) ? trim((string) $valid['notes']) : null,
                'created_by' => $actorId,
            ]);
            $order->save();

            foreach ($lines as $line) {
                $orderLine = new PurchaseOrderLine([
                    'inventory_item_id' => (int) $line['inventory_item_id'],
                    'quantity_ordered' => (string) BigDecimal::of((string) $line['quantity_ordered'])->toScale(2),
                    'quantity_received' => '0.00',
                    'unit_price' => isset($line['unit_price']) && $line['unit_price'] !== '' ? (string) $line['unit_price'] : null,
                ]);
                $orderLine->purchase_order_id = $order->id;
                $orderLine->clinic_id = $order->clinic_id;
                $orderLine->save();
            }

            return $order->load('lines');
        });
    }

    /**
     * Edita fecha prevista y notas. Una orden recibida queda bloqueada.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $order, array $data): PurchaseOrder
    {
        if ($order->status === PurchaseOrderStatus::Received) {
            throw ValidationException::withMessages(['order' => 'Una orden recibida ya no se puede editar.']);
        }

        $valid = Validator::make($data, [
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'expected_date.date_format' => 'La fecha prevista no es válida.',
            'notes.max' => 'Las notas no pueden pasar de 2000 caracteres.',
        ])->validate();

        if (array_key_exists('expected_date', $data)) {
            $order->expected_date = filled($valid['expected_date'] ?? null) ? $valid['expected_date'] : null;
        }
        if (array_key_exists('notes', $data)) {
            $order->notes = filled($valid['notes'] ?? null) ? trim((string) $valid['notes']) : null;
        }
        $order->save();

        return $order;
    }

    /** Cambio de estado explícito; «recibida» nunca se pone a mano. */
    public function transition(PurchaseOrder $order, string $toStatus): PurchaseOrder
    {
        $to = PurchaseOrderStatus::tryFrom($toStatus);

        if ($to === null) {
            throw ValidationException::withMessages(['status' => 'Estado desconocido.']);
        }

        return DB::transaction(function () use ($order, $to): PurchaseOrder {
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => 'No se puede pasar de «'.$locked->status->label().'» a «'.$to->label().'».',
                ]);
            }

            $locked->status = $to;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Registra una entrega. Cada entrada: purchase_order_line_id, quantity_received, quality (good|rejected).
     * La cantidad acumulada (recibido + entrada, buenas o rechazadas) no puede superar lo pedido.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    public function receive(PurchaseOrder $order, array $entries, ?int $actorId = null): PurchaseReceipt
    {
        $valid = Validator::make(['lines' => $entries], [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_line_id' => ['required', 'integer'],
            'lines.*.quantity_received' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'lines.*.quality' => ['required', Rule::in([PurchaseReceiptLine::QUALITY_GOOD, PurchaseReceiptLine::QUALITY_REJECTED])],
        ], [
            'lines.required' => 'Indica al menos una cantidad recibida.',
            'lines.min' => 'Indica al menos una cantidad recibida.',
            'lines.*.quantity_received.required' => 'Indica la cantidad recibida.',
            'lines.*.quantity_received.numeric' => 'La cantidad debe ser un número.',
            'lines.*.quantity_received.decimal' => 'La cantidad admite hasta 2 decimales.',
            'lines.*.quantity_received.gt' => 'La cantidad recibida debe ser mayor que cero.',
            'lines.*.quality.in' => 'La calidad debe ser «buenas» o «rechazadas».',
        ])->validate();

        return DB::transaction(function () use ($order, $valid, $actorId): PurchaseReceipt {
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isReceivable()) {
                throw ValidationException::withMessages([
                    'receive' => 'Una orden en estado «'.$locked->status->label().'» no se puede recibir. Primero márcala como enviada o confirmada.',
                ]);
            }

            /** @var Collection<int, PurchaseOrderLine> $lines */
            $lines = PurchaseOrderLine::query()->where('purchase_order_id', $locked->id)
                ->lockForUpdate()->get()->keyBy('id');

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['receive' => 'La orden no tiene líneas.']);
            }

            $receipt = new PurchaseReceipt([
                'purchase_order_id' => $locked->id,
                'received_at' => now(),
                'received_by' => $actorId,
            ]);
            $receipt->clinic_id = $locked->clinic_id;
            $receipt->save();

            foreach ($valid['lines'] as $entry) {
                $line = $lines->get((int) $entry['purchase_order_line_id']);

                if ($line === null) {
                    throw ValidationException::withMessages(['receive' => 'Una línea recibida no pertenece a esta orden.']);
                }

                $qty = BigDecimal::of((string) $entry['quantity_received'])->toScale(2);

                if (BigDecimal::of((string) $line->quantity_received)->plus($qty)->isGreaterThan((string) $line->quantity_ordered)) {
                    throw ValidationException::withMessages([
                        'receive' => 'La cantidad recibida de «'.($line->item->name ?? 'artículo').'» supera lo pedido.',
                    ]);
                }

                $receiptLine = new PurchaseReceiptLine([
                    'receipt_id' => $receipt->id,
                    'purchase_order_line_id' => $line->id,
                    'quantity_received' => (string) $qty,
                    'quality' => $entry['quality'],
                ]);
                $receiptLine->clinic_id = $locked->clinic_id;
                $receiptLine->save();

                if ($entry['quality'] !== PurchaseReceiptLine::QUALITY_GOOD) {
                    continue;
                }

                $line->quantity_received = (string) BigDecimal::of((string) $line->quantity_received)->plus($qty)->toScale(2);
                $line->save();

                [$updated] = $this->inventory->applyMovement(
                    clinicId: (int) $locked->clinic_id,
                    itemId: (int) $line->inventory_item_id,
                    delta: (string) $qty,
                    reason: StockMovementReason::PurchaseReceipt,
                    note: 'Orden de compra '.self::number($locked).' · recepción '.$receipt->id,
                    actorId: $actorId,
                    referenceType: self::REFERENCE_RECEIPT,
                    referenceId: (int) $receipt->id,
                );

                if ($updated === null) {
                    throw ValidationException::withMessages(['receive' => 'No se pudo actualizar el stock de un artículo de la orden.']);
                }
            }

            if ($lines->every(fn (PurchaseOrderLine $l): bool => $l->isFulfilled())) {
                $locked->status = PurchaseOrderStatus::Received;
                $locked->received_at = now();
                $locked->save();
            }

            return $receipt->load('lines');
        });
    }

    /** Número visible de la orden (p. ej. OC-000012). */
    public static function number(PurchaseOrder $order): string
    {
        return 'OC-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
    }

    /** Fecha local dd/mm/aaaa de creación. */
    public static function createdLocal(PurchaseOrder $order): string
    {
        return $order->created_at !== null ? ClinicClock::toLocal($order->created_at)->format('d/m/Y') : '—';
    }
}
