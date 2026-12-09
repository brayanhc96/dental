<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Models\Contact;
use App\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Proveedores (DentalPin `suppliers`): un proveedor es un contacto de tipo «Proveedor» más su ficha de
 * compra (web, condiciones de pago, plazo de entrega, preferido). Alta y edición tocan ambas filas en una
 * sola transacción; «eliminar» solo desactiva el contacto para conservar el historial.
 */
class SupplierService
{
    private const CONTACT_FIELDS = ['name', 'phone', 'email', 'address', 'notes'];

    private const SUPPLIER_FIELDS = ['website', 'payment_terms', 'lead_time_days', 'is_preferred'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Supplier
    {
        $valid = $this->validated($data);

        return DB::transaction(function () use ($valid): Supplier {
            $contact = new Contact(array_intersect_key($valid, array_flip(self::CONTACT_FIELDS)));
            $contact->contact_type = ContactType::Supplier;
            $contact->is_active = true;
            $contact->save();

            $supplier = new Supplier(array_intersect_key($valid, array_flip(self::SUPPLIER_FIELDS)));
            $supplier->id = $contact->id;
            $supplier->clinic_id = $contact->clinic_id;
            $supplier->save();

            return $supplier->setRelation('contact', $contact);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        $valid = $this->validated($data);

        DB::transaction(function () use ($supplier, $valid): void {
            $supplier->contact->fill(array_intersect_key($valid, array_flip(self::CONTACT_FIELDS)))->save();
            $supplier->fill(array_intersect_key($valid, array_flip(self::SUPPLIER_FIELDS)))->save();
        });

        return $supplier;
    }

    /** Desactivar (baja lógica) o reactivar: el estado vive en el contacto, como en el directorio. */
    public function setActive(Supplier $supplier, bool $active): void
    {
        $supplier->contact->update(['is_active' => $active]);
    }

    /** Busca un proveedor de la clínica actual; solo cuenta si su contacto sigue siendo de tipo «Proveedor». */
    public function find(int $id): Supplier
    {
        return $this->baseQuery()->with('contact')->findOrFail($id);
    }

    /**
     * Listado como DentalPin: búsqueda por nombre, teléfono o correo; filtro «preferido» (sí/no/todos);
     * los inactivos solo si se piden; orden alfabético; 20 por página.
     *
     * @return LengthAwarePaginator<int, Supplier>
     */
    public function list(?string $search = null, ?bool $preferred = null, bool $includeInactive = false, int $perPage = 20): LengthAwarePaginator
    {
        $search = trim((string) $search);

        return $this->baseQuery()
            ->with('contact')
            ->withCount(['items' => fn (Builder $q) => $q->where('supplier_items.is_active', true)])
            ->whereHas('contact', function (Builder $q) use ($search, $includeInactive): void {
                if (! $includeInactive) {
                    $q->where('contacts.is_active', true);
                }
                if ($search !== '') {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $q->where(fn (Builder $w) => $w->where('contacts.name', 'like', $like)
                        ->orWhere('contacts.phone', 'like', $like)
                        ->orWhere('contacts.email', 'like', $like));
                }
            })
            ->when($preferred !== null, fn (Builder $q) => $q->where('suppliers.is_preferred', $preferred))
            ->orderBy(Contact::query()->select('name')->whereColumn('contacts.id', 'suppliers.id')->limit(1))
            ->paginate(min(max($perPage, 1), 100));
    }

    /** @return Builder<Supplier> */
    private function baseQuery(): Builder
    {
        return Supplier::query()->whereHas('contact', fn (Builder $q) => $q->where('contacts.contact_type', ContactType::Supplier->value));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data): array
    {
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:2048'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'is_preferred' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Escribe el nombre del proveedor.',
            'name.max' => 'El nombre admite hasta 200 caracteres.',
            'phone.max' => 'El teléfono admite hasta 20 caracteres.',
            'email.email' => 'Escribe un correo válido.',
            'address.max' => 'La dirección admite hasta 2000 caracteres.',
            'notes.max' => 'Las notas admiten hasta 2000 caracteres.',
            'website.max' => 'La web admite hasta 2048 caracteres.',
            'payment_terms.max' => 'Las condiciones de pago admiten hasta 255 caracteres.',
            'lead_time_days.integer' => 'El plazo de entrega debe ser un número entero de días.',
            'lead_time_days.min' => 'El plazo de entrega no puede ser negativo.',
            'lead_time_days.max' => 'El plazo de entrega admite hasta 3650 días.',
            'is_preferred.boolean' => 'Indica si es proveedor preferido.',
        ])->validate();

        return [
            'name' => $valid['name'],
            'phone' => $valid['phone'] ?? null,
            'email' => $valid['email'] ?? null,
            'address' => $valid['address'] ?? null,
            'notes' => $valid['notes'] ?? null,
            'website' => $valid['website'] ?? null,
            'payment_terms' => $valid['payment_terms'] ?? null,
            'lead_time_days' => isset($valid['lead_time_days']) ? (int) $valid['lead_time_days'] : null,
            'is_preferred' => (bool) ($valid['is_preferred'] ?? false),
        ];
    }
}
