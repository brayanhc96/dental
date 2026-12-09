<?php

namespace App\Services;

use App\Enums\TreatmentItemStatus;
use App\Models\InventoryItem;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\TreatmentConsumable;
use App\Models\TreatmentPlanItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Insumos por tratamiento: qué artículos del inventario consume cada servicio del catálogo y en qué cantidad.
 * Al marcar un ítem del plan como hecho, descuenta esos insumos (cantidad del vínculo × cantidad del ítem).
 */
class TreatmentConsumableService
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function create(int|string|null $serviceId, int|string|null $itemId, string $quantity, ?string $note = null): TreatmentConsumable
    {
        $valid = $this->validated(['service_id' => $serviceId, 'inventory_item_id' => $itemId, 'quantity' => $quantity, 'note' => $note], creating: true);

        // Ambos extremos deben existir en la clínica del usuario (el scope de clínica filtra).
        $service = Service::query()->find($valid['service_id']);
        $item = InventoryItem::query()->find($valid['inventory_item_id']);

        if ($service === null) {
            throw ValidationException::withMessages(['service_id' => 'Ese tratamiento no existe en el catálogo.']);
        }

        if ($item === null) {
            throw ValidationException::withMessages(['inventory_item_id' => 'Ese artículo no existe en el inventario.']);
        }

        try {
            return TreatmentConsumable::query()->create([
                'service_id' => $service->id,
                'inventory_item_id' => $item->id,
                'quantity' => (string) BigDecimal::of($valid['quantity'])->toScale(2),
                'note' => $this->note($valid['note'] ?? null),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Se responde desde la restricción única: dos altas a la vez no terminan en error 500.
            throw ValidationException::withMessages(['inventory_item_id' => 'Este tratamiento ya consume este artículo.']);
        }
    }

    /** Cambia cantidad y nota (nota vacía la borra). */
    public function update(TreatmentConsumable $link, string $quantity, ?string $note): TreatmentConsumable
    {
        $valid = $this->validated(['quantity' => $quantity, 'note' => $note], creating: false);

        $link->update([
            'quantity' => (string) BigDecimal::of($valid['quantity'])->toScale(2),
            'note' => $this->note($valid['note'] ?? null),
        ]);

        return $link;
    }

    public function delete(TreatmentConsumable $link): void
    {
        $link->delete();
    }

    /**
     * Gancho del modelo: corre dentro de la transacción de TreatmentPlanService::setItemStatus.
     * Solo actúa en el paso a «hecho»; nunca lanza por falta de stock (se descuenta hasta cero).
     */
    public function onPlanItemUpdated(TreatmentPlanItem $item): void
    {
        if (! $item->wasChanged('status') || $item->status !== TreatmentItemStatus::Done || $item->service_id === null) {
            return;
        }

        $this->deductFor($item);
    }

    /**
     * @return list<array{inventory_item_id: int, name: string, requested: string, applied: string}>
     */
    public function deductFor(TreatmentPlanItem $item): array
    {
        $clinicId = (int) $item->clinic_id;
        $times = BigDecimal::of((string) ($item->quantity ?? '1'));

        if (! $times->isPositive()) {
            $times = BigDecimal::one();
        }

        $links = TreatmentConsumable::query()->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)
            ->where('service_id', $item->service_id)
            ->get(['inventory_item_id', 'quantity'])
            ->map(fn (TreatmentConsumable $link) => [
                (int) $link->inventory_item_id,
                (string) BigDecimal::of((string) $link->quantity)->multipliedBy($times)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values()
            ->all();

        if ($links === []) {
            return [];
        }

        return DB::transaction(fn () => $this->inventory->applyConsumption(
            $clinicId,
            $links,
            StockMovement::REFERENCE_TREATMENT,
            (int) $item->id,
            auth()->id(),
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $creating): array
    {
        $rules = [
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:200'],
        ];

        if ($creating) {
            $rules['service_id'] = ['required', 'integer'];
            $rules['inventory_item_id'] = ['required', 'integer'];
        }

        return Validator::make($data, $rules, [
            'service_id.required' => 'Elige un tratamiento.',
            'service_id.integer' => 'Elige un tratamiento.',
            'inventory_item_id.required' => 'Elige un artículo del inventario.',
            'inventory_item_id.integer' => 'Elige un artículo del inventario.',
            'quantity.required' => 'Indica la cantidad.',
            'quantity.numeric' => 'La cantidad debe ser un número.',
            'quantity.gt' => 'La cantidad debe ser mayor que cero.',
            'quantity.max' => 'La cantidad máxima es 9999.',
            'quantity.decimal' => 'Usa como máximo 2 decimales.',
            'note.max' => 'La nota admite hasta 200 caracteres.',
        ])->validate();
    }

    private function note(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note !== '' ? $note : null;
    }
}
