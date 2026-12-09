<?php

namespace App\Services;

use App\Enums\MedicationForm;
use App\Models\MedicationCatalogItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de medicamentos de la clínica (réplica funcional de DentalPin `medication_catalog`).
 *
 * - Nombre único por clínica sin distinguir mayúsculas ni espacios de los extremos (aviso amable aquí
 *   y, además, índice único en la base con colación `_ci`).
 * - Filtros: texto en el nombre, forma farmacéutica y activos/inactivos; orden por nombre.
 * - El set inicial de 56 medicamentos dentales se carga de forma idempotente.
 */
class MedicationCatalogService
{
    /**
     * Set inicial de la referencia (56 ítems), con los nombres en español (DCI) y la misma
     * dosis, unidad, forma y marca de «requiere receta» que DentalPin.
     *
     * @var list<array{0: string, 1: string|null, 2: string|null, 3: string, 4: bool}>
     */
    public const STARTER_SET = [
        // Antibióticos
        ['Amoxicilina 500 mg', '500', 'mg', 'capsule', true],
        ['Amoxicilina/Ácido clavulánico 875/125 mg', '875/125', 'mg', 'tablet', true],
        ['Penicilina V 500 mg', '500', 'mg', 'tablet', true],
        ['Metronidazol 250 mg', '250', 'mg', 'tablet', true],
        ['Metronidazol 500 mg', '500', 'mg', 'tablet', true],
        ['Azitromicina 500 mg', '500', 'mg', 'tablet', true],
        ['Claritromicina 500 mg', '500', 'mg', 'tablet', true],
        ['Clindamicina 300 mg', '300', 'mg', 'capsule', true],
        ['Cefalexina 500 mg', '500', 'mg', 'capsule', true],
        ['Doxiciclina 100 mg', '100', 'mg', 'capsule', true],
        ['Ciprofloxacino 500 mg', '500', 'mg', 'tablet', true],
        ['Eritromicina 500 mg', '500', 'mg', 'tablet', true],
        // Analgésicos
        ['Paracetamol 500 mg', '500', 'mg', 'tablet', false],
        ['Paracetamol 1 g', '1', 'g', 'tablet', false],
        ['Ibuprofeno 400 mg', '400', 'mg', 'tablet', false],
        ['Ibuprofeno 600 mg', '600', 'mg', 'tablet', true],
        ['Naproxeno 250 mg', '250', 'mg', 'tablet', false],
        ['Diclofenaco potásico 50 mg', '50', 'mg', 'tablet', true],
        ['Aceclofenaco 100 mg', '100', 'mg', 'tablet', true],
        ['Ketorolaco 10 mg', '10', 'mg', 'tablet', true],
        ['Tramadol 50 mg', '50', 'mg', 'capsule', true],
        ['Paracetamol/Codeína 500/30 mg', '500/30', 'mg', 'tablet', true],
        // Anestésicos locales
        ['Lidocaína 2% + epinefrina 1:100 000', null, null, 'injection', true],
        ['Articaína 4% + epinefrina 1:100 000', null, null, 'injection', true],
        ['Mepivacaína 3%', null, null, 'injection', true],
        ['Prilocaína 3%', null, null, 'injection', true],
        ['Bupivacaína 0.5% + epinefrina 1:200 000', null, null, 'injection', true],
        ['Benzocaína 20%', null, null, 'gel', false],
        // Botiquín de emergencia
        ['Adrenalina (epinefrina)', '1', 'mg/ml', 'injection', true],
        ['Salbutamol', '100', 'mcg/dosis', 'spray', true],
        ['Nitroglicerina (trinitrato de glicerilo)', '400', 'mcg/dosis', 'spray', true],
        ['Ácido acetilsalicílico', '300', 'mg', 'tablet', false],
        ['Glucosa gel oral', '40', '%', 'gel', false],
        ['Clorfenamina', '10', 'mg/ml', 'injection', true],
        // Corticoides
        ['Dexametasona', '4', 'mg', 'tablet', true],
        ['Prednisolona', '5', 'mg', 'tablet', true],
        ['Triamcinolona acetónido 0.1%', null, null, 'paste', true],
        ['Hidrocortisona 1%', null, null, 'cream', false],
        // Antifúngicos / antivirales
        ['Miconazol gel oral 2%', null, null, 'gel', true],
        ['Nistatina', '100000', 'U/ml', 'suspension', true],
        ['Fluconazol', '150', 'mg', 'capsule', true],
        ['Aciclovir', '200', 'mg', 'tablet', true],
        ['Aciclovir 5%', null, null, 'cream', true],
        ['Valaciclovir', '500', 'mg', 'tablet', true],
        // Higiene oral
        ['Clorhexidina 0.2%', null, null, 'mouthwash', false],
        ['Bencidamina 0.15%', null, null, 'mouthwash', false],
        ['Fluoruro de sodio barniz 5%', null, null, 'varnish', true],
        ['Nitrato de potasio 5%', null, null, 'gel', false],
        ['Peróxido de carbamida 10%', null, null, 'gel', false],
        ['Povidona yodada 1%', null, null, 'mouthwash', false],
        ['Cloruro de sodio 0.9%', null, null, 'mouthwash', false],
        ['Peróxido de hidrógeno 1.5%', null, null, 'mouthwash', false],
        // Digestivo / alergia
        ['Omeprazol', '20', 'mg', 'capsule', false],
        ['Ondansetrón', '4', 'mg', 'tablet', true],
        ['Loratadina', '10', 'mg', 'tablet', false],
        ['Difenhidramina', '25', 'mg', 'capsule', false],
    ];

    /**
     * @return LengthAwarePaginator<int, MedicationCatalogItem>
     */
    public function list(?string $search = null, ?string $form = null, ?bool $active = null, int $perPage = 50): LengthAwarePaginator
    {
        $search = trim((string) $search);

        return MedicationCatalogItem::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when(MedicationForm::tryFrom((string) $form) !== null, fn ($q) => $q->where('form', $form))
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): MedicationCatalogItem
    {
        $valid = $this->validate($this->normalize($data), false);
        $this->assertUniqueName($valid['name']);

        $item = new MedicationCatalogItem;
        $item->fill($valid);
        $this->saveItem($item);

        return $item;
    }

    /**
     * Edición parcial: solo cambian las claves presentes en $data.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(MedicationCatalogItem $item, array $data): MedicationCatalogItem
    {
        $valid = $this->validate($this->normalize($data), true);

        if (isset($valid['name']) && mb_strtolower($valid['name']) !== mb_strtolower(trim($item->name))) {
            $this->assertUniqueName($valid['name'], (int) $item->id);
        }

        $item->fill($valid);
        $this->saveItem($item);

        return $item;
    }

    /** Quita el medicamento de la lista; las recetas guardan su propia copia del texto. */
    public function delete(MedicationCatalogItem $item): void
    {
        $item->delete();
    }

    /**
     * Carga el set inicial en la clínica sin duplicar (salta nombres ya presentes).
     *
     * @return array{created: int, skipped: int}
     */
    public function seedStarterSet(?int $clinicId = null): array
    {
        $query = fn () => $clinicId === null
            ? MedicationCatalogItem::query()
            : MedicationCatalogItem::withoutGlobalScope('clinic')->where('clinic_id', $clinicId);

        $created = 0;
        $skipped = 0;

        foreach (self::STARTER_SET as [$name, $dose, $unit, $form, $rx]) {
            // Se pregunta a la base (misma colación que el índice único: ignora mayúsculas y tildes),
            // así «Ondansetron» escrito a mano cuenta como ya presente y no rompe la carga.
            if ($query()->where('name', $name)->exists()) {
                $skipped++;

                continue;
            }

            $item = new MedicationCatalogItem([
                'name' => $name,
                'dose' => $dose,
                'unit' => $unit,
                'form' => $form,
                'requires_prescription' => $rx,
                'is_active' => true,
            ]);

            if ($clinicId !== null) {
                $item->clinic_id = $clinicId;
            }

            $item->save();
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, bool $partial): array
    {
        $sometimes = $partial ? ['sometimes'] : [];

        return Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:150'],
            'dose' => [...$sometimes, 'nullable', 'string', 'max:50'],
            'unit' => [...$sometimes, 'nullable', 'string', 'max:20'],
            'form' => [...$sometimes, 'required', Rule::enum(MedicationForm::class)],
            'requires_prescription' => [...$sometimes, 'boolean'],
            'is_active' => [...$sometimes, 'boolean'],
        ], [
            'name.required' => 'Escribe el nombre del medicamento.',
            'name.max' => 'El nombre admite hasta 150 caracteres.',
            'dose.max' => 'La dosis admite hasta 50 caracteres.',
            'unit.max' => 'La unidad admite hasta 20 caracteres.',
            'form.required' => 'Elige la forma farmacéutica.',
            'form.enum' => 'Elige una forma farmacéutica válida.',
        ])->validate();
    }

    /** El índice único cierra la carrera de dos guardados a la vez; se responde con el mismo aviso. */
    private function saveItem(MedicationCatalogItem $item): void
    {
        try {
            $item->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya existe un medicamento con este nombre.']);
        }
    }

    private function assertUniqueName(string $name, ?int $ignoreId = null): void
    {
        $exists = MedicationCatalogItem::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Ya existe un medicamento con este nombre.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $data = array_intersect_key($data, array_flip(['name', 'dose', 'unit', 'form', 'requires_prescription', 'is_active']));

        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }
}
