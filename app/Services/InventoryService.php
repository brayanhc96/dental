<?php

namespace App\Services;

use App\Enums\InventoryCategory;
use App\Enums\StockMovementReason;
use App\Events\InventoryStockLow;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inventario: alta/edición de artículos, ajustes de stock y libro de movimientos.
 *
 * Todo cambio de cantidad pasa por {@see applyMovement()}: bloqueo de fila (SELECT … FOR UPDATE),
 * control de piso en cero y una fila en `stock_movements` en la misma transacción.
 */
class InventoryService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): InventoryItem
    {
        $valid = $this->validated($data, creating: true);

        return DB::transaction(function () use ($valid): InventoryItem {
            $item = new InventoryItem($this->attributes($valid));
            $item->stock_quantity = $valid['stock_quantity'];
            $item->created_by = auth()->id();
            $item->save();

            // El stock de apertura también es un movimiento: el historial empieza el primer día.
            if (BigDecimal::of($item->stock_quantity)->isPositive()) {
                $this->writeMovement($item, $item->stock_quantity, StockMovementReason::Initial, null, auth()->id());
            }

            $this->notifyIfCrossedLow($item, wasLow: false);

            return $item;
        });
    }

    /**
     * Edita datos del artículo. Un stock absoluto distinto al actual queda como «corrección» en el historial.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(InventoryItem $item, array $data): InventoryItem
    {
        $valid = $this->validated($data, creating: false);

        return DB::transaction(function () use ($item, $valid): InventoryItem {
            $locked = $this->lock($item->clinic_id, $item->id);
            $wasLow = $locked->isLowStock();

            $locked->fill($this->attributes($valid));

            if (($valid['stock_quantity'] ?? null) !== null && trim((string) $valid['stock_quantity']) !== '') {
                $new = BigDecimal::of($valid['stock_quantity'])->toScale(2);
                $delta = $new->minus((string) $locked->stock_quantity);

                if (! $delta->isZero()) {
                    $this->writeMovement($locked, (string) $delta, StockMovementReason::Correction, null, auth()->id());
                    $locked->stock_quantity = (string) $new;
                }
            }

            $locked->save();
            // Subir el mínimo por encima del stock también es un cruce a «bajo».
            $this->notifyIfCrossedLow($locked, $wasLow);

            return $locked;
        });
    }

    public function setActive(InventoryItem $item, bool $active): void
    {
        $item->update(['is_active' => $active]);
    }

    /** Solo se borra un artículo sin movimientos; con historial hay que desactivarlo. */
    public function delete(InventoryItem $item): void
    {
        if (StockMovement::query()->where('inventory_item_id', $item->id)->exists()) {
            throw ValidationException::withMessages([
                'item' => 'Este artículo tiene historial de movimientos. Desactívalo para conservar el registro.',
            ]);
        }

        $item->delete();
    }

    /**
     * Ajuste relativo (+/-) con motivo y nota. Se rechaza si dejaría el stock en negativo.
     */
    public function adjust(InventoryItem $item, string $delta, string $reason, ?string $note = null): InventoryItem
    {
        $valid = Validator::make(
            ['delta' => $delta, 'reason' => $reason, 'note' => $note],
            [
                'delta' => ['required', 'numeric', 'decimal:0,2', 'between:-9999999999,9999999999'],
                'reason' => ['required', Rule::in(array_map(fn (StockMovementReason $r) => $r->value, StockMovementReason::manual()))],
                'note' => ['nullable', 'string', 'max:200'],
            ],
            [
                'delta.required' => 'Indica la cantidad a ajustar.',
                'delta.numeric' => 'La cantidad debe ser un número.',
                'delta.decimal' => 'Usa como máximo 2 decimales.',
                'reason.in' => 'Elige un motivo válido.',
                'note.max' => 'La nota admite hasta 200 caracteres.',
            ],
        )->validate();

        if (BigDecimal::of((string) $valid['delta'])->isZero()) {
            throw ValidationException::withMessages(['delta' => 'La cantidad no puede ser cero.']);
        }

        return DB::transaction(function () use ($item, $valid): InventoryItem {
            $wasLow = $this->lock($item->clinic_id, $item->id)->isLowStock();

            [$updated] = $this->applyMovement(
                clinicId: $item->clinic_id,
                itemId: $item->id,
                delta: (string) $valid['delta'],
                reason: StockMovementReason::from($valid['reason']),
                note: ($valid['note'] ?? '') !== '' ? $valid['note'] : null,
                actorId: auth()->id(),
            );

            if ($updated === null) {
                throw ValidationException::withMessages(['delta' => 'El ajuste dejaría el stock por debajo de cero.']);
            }

            $this->notifyIfCrossedLow($updated, $wasLow);

            return $updated;
        });
    }

    /**
     * Único camino de escritura de cantidades. Debe correr dentro de una transacción.
     *
     * Con `clampAtZero` (descuento automático por tratamiento) una salida mayor al stock deja el stock en
     * cero y registra lo realmente aplicado: la atención clínica no se bloquea por el inventario.
     * Un consumo con referencia ya registrado para el mismo artículo se ignora (idempotencia).
     *
     * @return array{0: InventoryItem|null, 1: string|null} artículo actualizado y delta aplicado;
     *                                                      [null, null] si no existe o el ajuste se rechaza
     */
    public function applyMovement(
        int $clinicId,
        int $itemId,
        string $delta,
        StockMovementReason $reason,
        ?string $note = null,
        ?int $actorId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        bool $clampAtZero = false,
    ): array {
        $locked = InventoryItem::query()->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)->whereKey($itemId)->lockForUpdate()->first();

        if ($locked === null) {
            return [null, null];
        }

        $current = BigDecimal::of((string) $locked->stock_quantity);
        $new = $current->plus($delta)->toScale(2);

        if ($new->isNegative()) {
            if (! $clampAtZero) {
                return [null, null];
            }

            $new = BigDecimal::zero()->toScale(2);
        }

        $applied = (string) $new->minus($current)->toScale(2);

        if ($reason === StockMovementReason::Consumption && $referenceType !== null && $referenceId !== null) {
            $already = StockMovement::query()->withoutGlobalScope('clinic')
                ->where('clinic_id', $clinicId)
                ->where('reason', StockMovementReason::Consumption->value)
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->where('inventory_item_id', $itemId)
                ->exists();

            if ($already) {
                return [$locked, '0.00'];
            }
        }

        $locked->stock_quantity = (string) $new;
        $locked->save();

        $this->writeMovement($locked, $applied, $reason, $note, $actorId, $referenceType, $referenceId);

        return [$locked, $applied];
    }

    /**
     * Descuenta insumos ya resueltos por el llamador (pares [id de artículo, cantidad]).
     *
     * @param  list<array{0: int, 1: string}>  $links
     * @return list<array{inventory_item_id: int, name: string, requested: string, applied: string}>
     */
    public function applyConsumption(int $clinicId, array $links, ?string $referenceType, ?int $referenceId, ?int $actorId): array
    {
        return DB::transaction(function () use ($clinicId, $links, $referenceType, $referenceId, $actorId): array {
            $applied = [];

            foreach ($links as [$itemId, $quantity]) {
                [$updated, $delta] = $this->applyMovement(
                    clinicId: $clinicId,
                    itemId: $itemId,
                    delta: (string) BigDecimal::of($quantity)->negated(),
                    reason: StockMovementReason::Consumption,
                    actorId: $actorId,
                    referenceType: $referenceType,
                    referenceId: $referenceId,
                    clampAtZero: true,
                );

                if ($updated === null || $delta === null) {
                    continue;
                }

                $before = BigDecimal::of((string) $updated->stock_quantity)->minus($delta);
                $wasLow = $before->isLessThanOrEqualTo((string) $updated->min_quantity);
                $this->notifyIfCrossedLow($updated, $wasLow);

                $applied[] = [
                    'inventory_item_id' => $updated->id,
                    'name' => $updated->name,
                    'requested' => (string) BigDecimal::of($quantity)->toScale(2),
                    'applied' => $delta,
                ];
            }

            return $applied;
        });
    }

    /**
     * Valor del stock: solo artículos activos con costo unitario conocido.
     *
     * @return array{total: Money, valued: int, unvalued: int}
     */
    public function valuation(): array
    {
        $total = Money::zero();
        $valued = 0;
        $unvalued = 0;

        InventoryItem::query()->active()->get(['id', 'stock_quantity', 'unit_cost'])
            ->each(function (InventoryItem $item) use (&$total, &$valued, &$unvalued): void {
                if ($item->unit_cost === null) {
                    $unvalued++;

                    return;
                }

                $valued++;
                $total = $total->plus($item->unit_cost->multipliedBy((string) $item->stock_quantity));
            });

        return ['total' => $total, 'valued' => $valued, 'unvalued' => $unvalued];
    }

    private function lock(int $clinicId, int $itemId): InventoryItem
    {
        return InventoryItem::query()->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)->whereKey($itemId)->lockForUpdate()->firstOrFail();
    }

    private function writeMovement(
        InventoryItem $item,
        string $delta,
        StockMovementReason $reason,
        ?string $note,
        ?int $actorId,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        $movement = new StockMovement([
            'inventory_item_id' => $item->id,
            'delta' => $delta,
            'reason' => $reason,
            'note' => $note,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'created_by' => $actorId,
        ]);
        $movement->clinic_id = $item->clinic_id;
        $movement->save();

        return $movement;
    }

    /** Avisa una sola vez, en el cruce de «suficiente» a «bajo». */
    private function notifyIfCrossedLow(InventoryItem $item, bool $wasLow): void
    {
        if ($wasLow || ! $item->isLowStock()) {
            return;
        }

        $clinicId = (int) $item->clinic_id;
        $event = new InventoryStockLow($clinicId, (int) $item->id, $item->name, (string) $item->stock_quantity, (string) $item->min_quantity);
        DB::afterCommit(fn () => event($event));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $creating): array
    {
        $quantity = ['numeric', 'min:0', 'max:9999999999', 'decimal:0,2'];

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::enum(InventoryCategory::class)],
            'unit' => ['nullable', 'string', 'max:20'],
            'stock_quantity' => ['nullable', ...$quantity],
            'min_quantity' => ['nullable', ...$quantity],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Escribe el nombre del artículo.',
            'name.max' => 'El nombre admite hasta 200 caracteres.',
            'category.required' => 'Elige una categoría.',
            'category.enum' => 'Elige una categoría válida.',
            'unit.max' => 'La unidad admite hasta 20 caracteres.',
            'stock_quantity.min' => 'El stock no puede ser negativo.',
            'stock_quantity.numeric' => 'El stock debe ser un número.',
            'stock_quantity.decimal' => 'Usa como máximo 2 decimales.',
            'min_quantity.min' => 'El mínimo no puede ser negativo.',
            'min_quantity.numeric' => 'El mínimo debe ser un número.',
            'min_quantity.decimal' => 'Usa como máximo 2 decimales.',
            'unit_cost.min' => 'El costo no puede ser negativo.',
            'unit_cost.numeric' => 'El costo debe ser un número.',
            'unit_cost.decimal' => 'Usa como máximo 2 decimales.',
        ])->validate();

        $valid['name'] = trim((string) $valid['name']);

        if ($creating) {
            $opening = trim((string) ($valid['stock_quantity'] ?? ''));
            $valid['stock_quantity'] = (string) BigDecimal::of($opening !== '' ? $opening : '0')->toScale(2);
        }

        return $valid;
    }

    /**
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    private function attributes(array $valid): array
    {
        $unit = trim((string) ($valid['unit'] ?? ''));
        $notes = trim((string) ($valid['notes'] ?? ''));
        $minQuantity = (string) ($valid['min_quantity'] ?? '');
        $unitCost = (string) ($valid['unit_cost'] ?? '');

        return [
            'name' => $valid['name'],
            'category' => $valid['category'],
            'unit' => $unit !== '' ? $unit : 'unidades',
            'min_quantity' => $minQuantity !== '' ? (string) BigDecimal::of($minQuantity)->toScale(2) : '0.00',
            'unit_cost' => $unitCost !== '' ? $unitCost : null,
            'notes' => $notes !== '' ? $notes : null,
        ];
    }
}
