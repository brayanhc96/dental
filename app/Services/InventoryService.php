<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Exceptions\DomainRuleException;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ServiceConsumable;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventario de insumos: el stock solo cambia a través de movimientos (kardex append-only).
 * Entrada suma, salida resta (sin pasar de cero), ajuste fija el stock contado.
 * El descuento por tratamiento es automático e idempotente por (ítem del plan, insumo).
 */
final class InventoryService
{
    public const REORDER_WINDOW_DAYS = 90;

    public const REORDER_COVER_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    public function receive(InventoryItem $item, string $quantity, User $actor, ?string $unitCost = null, ?string $reason = null): InventoryMovement
    {
        $this->authorize($actor);
        $qty = $this->quantity($quantity, 'cantidad', allowZero: false);
        $cost = $unitCost === null || trim($unitCost) === '' ? null : $this->cost($unitCost);

        return $this->apply($item, InventoryMovementType::In, $qty, $actor, $this->reason($reason, required: false), $cost);
    }

    public function issue(InventoryItem $item, string $quantity, User $actor, string $reason): InventoryMovement
    {
        $this->authorize($actor);
        $qty = $this->quantity($quantity, 'cantidad', allowZero: false);

        return $this->apply($item, InventoryMovementType::Out, $qty->negated(), $actor, $this->reason($reason, required: true));
    }

    /** Ajuste por conteo físico: $counted es el stock real; el movimiento guarda la diferencia. */
    public function adjust(InventoryItem $item, string $counted, User $actor, string $reason): InventoryMovement
    {
        $this->authorize($actor);
        $qty = $this->quantity($counted, 'stock contado', allowZero: true);

        return $this->apply($item, InventoryMovementType::Adjustment, $qty, $actor, $this->reason($reason, required: true));
    }

    /**
     * Descuenta los insumos del servicio al marcar el ítem del plan como hecho.
     * Si falta stock, descuenta lo disponible (nunca bloquea la atención clínica) y lo deja en la auditoría.
     *
     * @return list<InventoryMovement>
     */
    public function consumeForPlanItem(TreatmentPlanItem $planItem, User $actor): array
    {
        if ($planItem->service_id === null) {
            return [];
        }

        $moves = [];

        foreach (ServiceConsumable::query()->where('service_id', $planItem->service_id)->get() as $consumable) {
            $need = BigDecimal::of((string) $consumable->quantity)->multipliedBy((string) $planItem->quantity)->toScale(3, RoundingMode::HalfUp);
            $toTake = $need->minus($this->netConsumed($planItem, $consumable->inventory_item_id));

            if (! $toTake->isGreaterThan(0)) {
                continue;
            }

            $move = DB::transaction(function () use ($consumable, $planItem, $toTake, $actor): ?InventoryMovement {
                $item = InventoryItem::query()->whereKey($consumable->inventory_item_id)->lockForUpdate()->first();

                if ($item === null) {
                    return null;
                }

                $available = BigDecimal::of((string) $item->stock);
                $take = $toTake->isGreaterThan($available) ? $available : $toTake;

                if (! $take->isGreaterThan(0)) {
                    $this->audit->log('inventory.shortage', $item, [], ['plan_item_id' => $planItem->id, 'missing' => (string) $toTake]);

                    return null;
                }

                if ($take->isLessThan($toTake)) {
                    $this->audit->log('inventory.shortage', $item, [], ['plan_item_id' => $planItem->id, 'missing' => (string) $toTake->minus($take)]);
                }

                return $this->apply($item, InventoryMovementType::Out, $take->negated(), $actor, 'Tratamiento: '.mb_substr((string) $planItem->description, 0, 200), null, $planItem->id);
            });

            if ($move !== null) {
                $moves[] = $move;
            }
        }

        return $moves;
    }

    /**
     * Devuelve al stock lo descontado por un ítem del plan que deja de estar «hecho».
     *
     * @return list<InventoryMovement>
     */
    public function restoreForPlanItem(TreatmentPlanItem $planItem, User $actor): array
    {
        $moves = [];

        $itemIds = InventoryMovement::query()->where('treatment_plan_item_id', $planItem->id)->distinct()->pluck('inventory_item_id');

        foreach ($itemIds as $inventoryItemId) {
            $net = $this->netConsumed($planItem, (int) $inventoryItemId);

            if (! $net->isGreaterThan(0)) {
                continue;
            }

            $moves[] = DB::transaction(function () use ($inventoryItemId, $planItem, $net, $actor): InventoryMovement {
                $item = InventoryItem::query()->whereKey($inventoryItemId)->lockForUpdate()->firstOrFail();

                return $this->apply($item, InventoryMovementType::In, $net, $actor, 'Reverso: tratamiento reabierto ('.mb_substr((string) $planItem->description, 0, 180).')', null, $planItem->id);
            });
        }

        return $moves;
    }

    /**
     * Sugerencia de reposición: consumo de los últimos 90 días → cobertura de 30 días + stock mínimo.
     *
     * @return Collection<int, array{item: InventoryItem, used: string, daily: string, days_cover: ?string, suggested: string}>
     */
    public function reorderSuggestions(): Collection
    {
        $since = now()->subDays(self::REORDER_WINDOW_DAYS);

        // Salidas suman consumo; el reverso de un tratamiento (entrada con ítem de plan) lo resta.
        $used = InventoryMovement::query()
            ->where('created_at', '>=', $since)
            ->groupBy('inventory_item_id')
            ->selectRaw("inventory_item_id, SUM(CASE WHEN type = 'out' THEN -quantity WHEN type = 'in' AND treatment_plan_item_id IS NOT NULL THEN -quantity ELSE 0 END) as used")
            ->pluck('used', 'inventory_item_id');

        $rows = [];

        foreach (InventoryItem::query()->with('supplier:id,name')->where('is_active', true)->orderBy('name')->get() as $item) {
            $consumed = BigDecimal::of((string) ($used[$item->id] ?? '0'));
            $consumed = $consumed->isLessThan(0) ? BigDecimal::zero() : $consumed;
            $daily = $consumed->dividedBy(self::REORDER_WINDOW_DAYS, 3, RoundingMode::HalfUp);
            $target = $daily->multipliedBy(self::REORDER_COVER_DAYS)->plus((string) $item->min_stock);
            $missing = $target->minus((string) $item->stock);

            if (! $missing->isGreaterThan(0)) {
                continue;
            }

            $rows[] = [
                'item' => $item,
                'used' => (string) $consumed->toScale(3),
                'daily' => (string) $daily,
                'days_cover' => $daily->isGreaterThan(0)
                    ? (string) BigDecimal::of((string) $item->stock)->dividedBy($daily, 0, RoundingMode::Down)
                    : null,
                'suggested' => (string) $missing->toScale(0, RoundingMode::Ceiling),
            ];
        }

        return collect($rows)->sortByDesc(fn (array $row) => (float) $row['suggested'])->values();
    }

    /** Lo descontado y no devuelto de un insumo por un ítem del plan (positivo = consumido). */
    private function netConsumed(TreatmentPlanItem $planItem, int $inventoryItemId): BigDecimal
    {
        $sum = InventoryMovement::query()
            ->where('treatment_plan_item_id', $planItem->id)
            ->where('inventory_item_id', $inventoryItemId)
            ->sum('quantity');

        return BigDecimal::of((string) $sum)->negated()->toScale(3, RoundingMode::HalfUp);
    }

    private function apply(InventoryItem $item, InventoryMovementType $type, BigDecimal $signed, User $actor, ?string $reason, ?Money $unitCost = null, ?int $planItemId = null): InventoryMovement
    {
        return DB::transaction(function () use ($item, $type, $signed, $actor, $reason, $unitCost, $planItemId): InventoryMovement {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $before = BigDecimal::of((string) $locked->stock);

            // Ajuste: $signed trae el stock contado; el movimiento guarda la diferencia.
            $delta = $type === InventoryMovementType::Adjustment ? $signed->minus($before) : $signed;
            $after = $before->plus($delta);

            if ($after->isLessThan(0)) {
                throw new DomainRuleException('No hay stock suficiente de '.$locked->name.' (disponible: '.$before.' '.$locked->unit.').', 'quantity');
            }

            $updates = ['stock' => (string) $after->toScale(3)];

            if ($type === InventoryMovementType::In && $unitCost !== null) {
                $updates['cost'] = $unitCost;
            }

            $locked->update($updates);

            $movement = InventoryMovement::query()->create([
                'clinic_id' => $locked->clinic_id,
                'inventory_item_id' => $locked->id,
                'user_id' => $actor->id,
                'type' => $type,
                'quantity' => (string) $delta->toScale(3),
                'stock_after' => (string) $after->toScale(3),
                'unit_cost' => $unitCost,
                'reason' => $reason,
                'treatment_plan_item_id' => $planItemId,
            ]);

            $this->audit->log('inventory.'.$type->value, $locked, ['stock' => (string) $before], ['stock' => (string) $after, 'movement_id' => $movement->id]);

            $item->refresh();

            return $movement;
        });
    }

    private function quantity(string $value, string $label, bool $allowZero): BigDecimal
    {
        $value = trim(str_replace(',', '.', $value));

        if ($value === '' || ! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $value)) {
            throw new DomainRuleException("Revisa el campo {$label}: usa un número con hasta 3 decimales.", 'quantity');
        }

        $qty = BigDecimal::of($value)->toScale(3);

        if (! $allowZero && ! $qty->isGreaterThan(0)) {
            throw new DomainRuleException("La {$label} debe ser mayor que cero.", 'quantity');
        }

        return $qty;
    }

    private function cost(string $value): Money
    {
        $value = trim(str_replace(',', '.', $value));

        if (! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value)) {
            throw new DomainRuleException('Revisa el costo unitario.', 'unit_cost');
        }

        return Money::of($value);
    }

    private function reason(?string $reason, bool $required): ?string
    {
        $reason = trim((string) $reason);

        if ($required && mb_strlen($reason) < 3) {
            throw new DomainRuleException('Indica el motivo del movimiento.', 'reason');
        }

        return $reason === '' ? null : mb_substr($reason, 0, 255);
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('inventory.manage')) {
            throw new DomainRuleException('No tienes permiso para mover el inventario.');
        }
    }
}
