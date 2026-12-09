<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\InventoryItem;
use App\Models\Supplier;
use App\Models\SupplierItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Precios por insumo (DentalPin `supplier_items`): qué proveedor vende cada artículo del inventario,
 * con su código y precio. Un mismo insumo puede tener varios proveedores; cada par proveedor-insumo
 * existe una sola vez. Quitar el vínculo lo desactiva; volver a vincular el par lo reactiva (mismo id).
 */
class SupplierItemService
{
    public function __construct(private readonly SupplierService $suppliers) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): SupplierItem
    {
        $data = $this->normalize($data);

        $valid = Validator::make($data, [
            'supplier_id' => ['required', 'integer'],
            'inventory_item_id' => ['required', 'integer'],
            ...$this->priceRules(),
        ], [
            'supplier_id.required' => 'Elige el proveedor.',
            'supplier_id.integer' => 'Elige un proveedor válido.',
            'inventory_item_id.required' => 'Elige el insumo.',
            'inventory_item_id.integer' => 'Elige un insumo válido.',
            ...$this->priceMessages(),
        ])->validate();

        // Ambos extremos se validan dentro de la clínica (scope global), no con `exists` que lo ignora.
        $supplier = $this->resolveSupplier((int) $valid['supplier_id']);
        $item = InventoryItem::query()->find((int) $valid['inventory_item_id']);

        if ($supplier === null) {
            throw ValidationException::withMessages(['supplier_id' => 'El proveedor no existe en esta clínica.']);
        }
        if ($item === null) {
            throw ValidationException::withMessages(['inventory_item_id' => 'El insumo no existe en esta clínica.']);
        }

        try {
            return $this->link($supplier, $item, $valid);
        } catch (UniqueConstraintViolationException) {
            // Dos altas simultáneas del mismo par: la segunda choca con el índice único (409 en la referencia).
            throw ValidationException::withMessages(['inventory_item_id' => 'Este proveedor ya tiene un precio para este insumo. Edítalo en lugar de crear otro.']);
        }
    }

    /**
     * @param  array<string, mixed>  $valid
     */
    private function link(Supplier $supplier, InventoryItem $item, array $valid): SupplierItem
    {
        return DB::transaction(function () use ($supplier, $item, $valid): SupplierItem {
            $link = SupplierItem::query()
                ->where('supplier_id', $supplier->id)
                ->where('inventory_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if ($link !== null && $link->is_active) {
                throw ValidationException::withMessages(['inventory_item_id' => 'Este proveedor ya tiene un precio para este insumo. Edítalo en lugar de crear otro.']);
            }

            $link ??= new SupplierItem(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id]);
            $link->fill([
                'supplier_sku' => $valid['supplier_sku'] ?? null,
                'price' => $valid['price'] ?? null,
                'is_active' => true,
            ])->save();

            return $link;
        });
    }

    /**
     * Solo cambia código y precio; proveedor e insumo del vínculo no se mueven.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SupplierItem $link, array $data): SupplierItem
    {
        $valid = Validator::make($this->normalize($data), $this->priceRules(), $this->priceMessages())->validate();

        $link->fill([
            'supplier_sku' => $valid['supplier_sku'] ?? null,
            'price' => $valid['price'] ?? null,
        ])->save();

        return $link;
    }

    public function deactivate(SupplierItem $link): void
    {
        $link->update(['is_active' => false]);
    }

    /** Un vínculo activo de la clínica actual. */
    public function find(int $id): SupplierItem
    {
        return SupplierItem::query()->active()->with(['supplier.contact', 'inventoryItem'])->findOrFail($id);
    }

    /**
     * Vínculos activos, filtrables por proveedor y por insumo, ordenados por proveedor y luego insumo.
     *
     * @return LengthAwarePaginator<int, SupplierItem>
     */
    public function list(?int $supplierId = null, ?int $inventoryItemId = null, int $perPage = 20): LengthAwarePaginator
    {
        return SupplierItem::query()
            ->active()
            ->with(['supplier.contact', 'inventoryItem'])
            ->when($supplierId !== null, fn (Builder $q) => $q->where('supplier_items.supplier_id', $supplierId))
            ->when($inventoryItemId !== null, fn (Builder $q) => $q->where('supplier_items.inventory_item_id', $inventoryItemId))
            ->orderBy(Contact::query()->select('name')->whereColumn('contacts.id', 'supplier_items.supplier_id')->limit(1))
            ->orderBy(InventoryItem::query()->select('name')->whereColumn('inventory_items.id', 'supplier_items.inventory_item_id')->limit(1))
            ->paginate(min(max($perPage, 1), 100));
    }

    private function resolveSupplier(int $id): ?Supplier
    {
        try {
            return $this->suppliers->find($id);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }

    /** @return array<string, list<string>> */
    private function priceRules(): array
    {
        return [
            'supplier_sku' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
        ];
    }

    /** @return array<string, string> */
    private function priceMessages(): array
    {
        return [
            'supplier_sku.max' => 'El código del proveedor admite hasta 100 caracteres.',
            'price.numeric' => 'El precio debe ser un número.',
            'price.min' => 'El precio no puede ser negativo.',
            'price.max' => 'El precio es demasiado alto.',
            'price.decimal' => 'El precio admite hasta 2 decimales.',
        ];
    }
}
