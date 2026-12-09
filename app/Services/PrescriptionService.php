<?php

namespace App\Services;

use App\Enums\PrescriptionStatus;
use App\Events\PrescriptionCancelled;
use App\Events\PrescriptionIssued;
use App\Models\MedicationCatalogItem;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Recetas clínicas (réplica funcional de DentalPin `prescriptions`).
 *
 * - Borrador: se crea y edita; las líneas se reemplazan completas al guardar.
 * - Emitir: solo un borrador con al menos una línea. Congela prescriptor (nombre y COP) y fecha.
 * - Anular: desde borrador o emitida; error si ya estaba anulada. Nunca se borra ni se edita una emitida.
 * - Plantillas: combinaciones favoritas por clínica, nombre único.
 * - Avisos: alergias del paciente para el banner de seguridad; nunca bloquean la emisión.
 */
class PrescriptionService
{
    /**
     * @return Collection<int, Prescription>
     */
    public function listForPatient(Patient $patient): Collection
    {
        return Prescription::query()
            ->where('patient_id', $patient->id)
            ->with('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<int|string, mixed>  $items
     */
    public function createDraft(Patient $patient, User $prescriber, array $items, ?string $notes = null): Prescription
    {
        $lines = $this->validItems($items);

        return DB::transaction(function () use ($patient, $prescriber, $lines, $notes): Prescription {
            $prescription = new Prescription;
            $prescription->patient_id = $patient->id;
            $prescription->prescriber_id = $prescriber->id;
            $prescription->status = PrescriptionStatus::Draft;
            $prescription->notes = $this->cleanNotes($notes);
            $prescription->save();

            $this->writeItems($prescription, $lines);

            return $prescription->load('items');
        });
    }

    /**
     * @param  array<int|string, mixed>  $items
     */
    public function updateDraft(Prescription $prescription, array $items, ?string $notes = null): Prescription
    {
        $lines = $this->validItems($items);
        $notes = $this->cleanNotes($notes);

        DB::transaction(function () use ($prescription, $lines, $notes): void {
            // Fila bloqueada y estado releído: si otra pestaña la emitió, no se tocan sus líneas.
            $locked = $this->lock($prescription);
            $this->assertDraft($locked);

            $locked->notes = $notes;
            $locked->save();

            $locked->items()->delete();
            $this->writeItems($locked, $lines);
        });

        return $prescription->refresh()->load('items');
    }

    /**
     * Como DentalPin, quien emite queda como prescriptor (y es quien firma): se congelan su nombre y COP.
     */
    public function issue(Prescription $prescription, User $issuer): Prescription
    {
        DB::transaction(function () use ($prescription, $issuer): void {
            $locked = $this->lock($prescription);
            $this->assertDraft($locked);

            if (! $locked->items()->exists()) {
                throw ValidationException::withMessages(['prescription' => 'No se puede emitir una receta sin medicamentos.']);
            }

            $locked->prescriber_id = $issuer->id;
            $locked->prescriber_name = trim(($issuer->title_prefix ? $issuer->title_prefix.' ' : '').$issuer->name);
            $locked->license_number = filled($issuer->cop_number) ? (string) $issuer->cop_number : null;
            $locked->status = PrescriptionStatus::Issued;
            $locked->issued_at = now();
            $locked->save();
        });

        $prescription->refresh();
        PrescriptionIssued::dispatch((int) $prescription->clinic_id, (int) $prescription->id, (int) $prescription->patient_id);

        return $prescription;
    }

    public function cancel(Prescription $prescription): Prescription
    {
        DB::transaction(function () use ($prescription): void {
            $locked = $this->lock($prescription);

            if ($locked->status === PrescriptionStatus::Cancelled) {
                throw ValidationException::withMessages(['prescription' => 'La receta ya está anulada.']);
            }

            $locked->status = PrescriptionStatus::Cancelled;
            $locked->save();
        });

        $prescription->refresh();
        PrescriptionCancelled::dispatch((int) $prescription->clinic_id, (int) $prescription->id, (int) $prescription->patient_id);

        return $prescription;
    }

    private function lock(Prescription $prescription): Prescription
    {
        return Prescription::query()->lockForUpdate()->findOrFail($prescription->id);
    }

    /**
     * Alergias registradas en la anamnesis para el banner «Revisar antes de emitir».
     * DentalPin añade cruces de interacciones de un módulo de referencia médica que aquí no existe.
     *
     * @return array{allergies: list<string>, interaction_flags: list<string>}
     */
    public function warnings(Patient $patient): array
    {
        $history = $patient->medicalHistory()->first();
        $allergies = [];

        if ($history !== null && $history->has_allergies === true) {
            $allergies[] = filled($history->allergies) ? 'Alergias: '.trim((string) $history->allergies) : 'Alergias registradas';
        }

        return ['allergies' => $allergies, 'interaction_flags' => []];
    }

    /**
     * @return Collection<int, PrescriptionTemplate>
     */
    public function templates(): Collection
    {
        return PrescriptionTemplate::query()->orderBy('name')->get();
    }

    /**
     * @param  array<int|string, mixed>  $items
     */
    public function createTemplate(string $name, array $items): PrescriptionTemplate
    {
        $name = $this->validTemplateName($name);
        $lines = $this->validItems($items);
        $this->assertUniqueTemplateName($name);

        $template = new PrescriptionTemplate;
        $template->name = $name;
        $template->items = $lines;
        $this->saveTemplate($template);

        return $template;
    }

    public function renameTemplate(PrescriptionTemplate $template, string $name): PrescriptionTemplate
    {
        $name = $this->validTemplateName($name);

        if (mb_strtolower($name) !== mb_strtolower($template->name)) {
            $this->assertUniqueTemplateName($name, (int) $template->id);
        }

        $template->name = $name;
        $this->saveTemplate($template);

        return $template;
    }

    /** Las plantillas son configuración, no historia clínica: se pueden borrar. */
    public function deleteTemplate(PrescriptionTemplate $template): void
    {
        $template->delete();
    }

    /**
     * Línea prellenada desde el catálogo (nombre, dosis y unidad) con enlace blando.
     *
     * @return array<string, mixed>
     */
    public function lineFromCatalog(MedicationCatalogItem $item): array
    {
        return [
            'catalog_ref' => $item->id,
            'medication_name' => $item->name,
            'dosage' => (string) $item->dose,
            'unit' => (string) $item->unit,
            'route' => '',
            'frequency' => '',
            'duration' => '',
            'instructions' => '',
        ];
    }

    /**
     * Quita las líneas sin nombre y valida el resto. Un borrador necesita al menos una línea.
     * Acepta claves no consecutivas (formularios Livewire) y las renumera.
     *
     * @param  array<int|string, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public function validItems(array $items): array
    {
        $lines = [];

        foreach (array_values($items) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $line = [];

            foreach (PrescriptionItem::FIELDS as $field) {
                $value = $item[$field] ?? null;
                $line[$field] = is_string($value) && trim($value) !== '' ? trim($value) : (is_string($value) ? null : $value);
            }

            if ($line['medication_name'] === null) {
                continue;
            }

            $ref = $item['catalog_ref'] ?? null;
            $ref = filter_var($ref, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $line['catalog_ref'] = $ref === false ? null : $ref;
            $lines[] = $line;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Añade al menos un medicamento antes de guardar.']);
        }

        $rules = [];
        $messages = [];

        foreach (array_keys($lines) as $i) {
            $n = $i + 1;
            $rules += [
                "$i.medication_name" => ['required', 'string', 'max:150'],
                "$i.dosage" => ['nullable', 'string', 'max:50'],
                "$i.unit" => ['nullable', 'string', 'max:20'],
                "$i.route" => ['nullable', 'string', 'max:50'],
                "$i.frequency" => ['nullable', 'string', 'max:100'],
                "$i.duration" => ['nullable', 'string', 'max:100'],
                "$i.instructions" => ['nullable', 'string', 'max:2000'],
            ];
            $messages += [
                "$i.medication_name.max" => "Línea $n: el medicamento admite hasta 150 caracteres.",
                "$i.dosage.max" => "Línea $n: la dosis admite hasta 50 caracteres.",
                "$i.unit.max" => "Línea $n: la unidad admite hasta 20 caracteres.",
                "$i.route.max" => "Línea $n: la vía admite hasta 50 caracteres.",
                "$i.frequency.max" => "Línea $n: la frecuencia admite hasta 100 caracteres.",
                "$i.duration.max" => "Línea $n: la duración admite hasta 100 caracteres.",
                "$i.instructions.max" => "Línea $n: las indicaciones admiten hasta 2000 caracteres.",
            ];
        }

        $validator = Validator::make($lines, $rules, $messages);

        if ($validator->fails()) {
            throw ValidationException::withMessages(['items' => $validator->errors()->first()]);
        }

        return $lines;
    }

    private function assertDraft(Prescription $prescription): void
    {
        if (! $prescription->isDraft()) {
            throw ValidationException::withMessages([
                'prescription' => 'Solo se puede modificar una receta en borrador (esta está «'.$prescription->status->label().'»).',
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeItems(Prescription $prescription, array $lines): void
    {
        foreach ($lines as $position => $line) {
            $item = new PrescriptionItem($line);
            $item->clinic_id = $prescription->clinic_id;
            $item->prescription_id = $prescription->id;
            $item->sort_order = $position;
            $item->save();
        }
    }

    private function cleanNotes(?string $notes): ?string
    {
        $notes = trim((string) $notes);

        if (mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages(['notes' => 'Las notas admiten hasta 2000 caracteres.']);
        }

        return $notes === '' ? null : $notes;
    }

    private function validTemplateName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['template_name' => 'Escribe un nombre de plantilla (máximo 100 caracteres).']);
        }

        return $name;
    }

    /** El índice único cierra la carrera de dos guardados a la vez; se responde con el mismo aviso. */
    private function saveTemplate(PrescriptionTemplate $template): void
    {
        try {
            $template->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['template_name' => 'Ya existe una plantilla con este nombre.']);
        }
    }

    private function assertUniqueTemplateName(string $name, ?int $ignoreId = null): void
    {
        $exists = PrescriptionTemplate::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['template_name' => 'Ya existe una plantilla con este nombre.']);
        }
    }
}
