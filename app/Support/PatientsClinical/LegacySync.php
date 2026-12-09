<?php

namespace App\Support\PatientsClinical;

use Illuminate\Support\Facades\DB;

/**
 * Tras cada cambio en la anamnesis normalizada, vuelve a escribir el resumen en las columnas antiguas de
 * `medical_histories` (alergias, medicación actual, condiciones, enfermedades actuales). Así el banner de
 * alertas, el aviso de alergias de las recetas y la ficha (que leen esas columnas) siguen al día sin
 * tocarlos. Las tablas normalizadas son la fuente; estas columnas son solo el resumen.
 */
final class LegacySync
{
    /** Nombre del registro que se crea cuando la anamnesis decía «tiene alergias» sin detalle. */
    public const UNSPECIFIED_ALLERGY = 'Alergia sin especificar';

    public const FULL_TEXT_PREFIX = 'Texto completo copiado de la anamnesis: ';

    public function sync(int $patientId): void
    {
        $history = DB::table('medical_histories')->where('patient_id', $patientId)->lockForUpdate()->first();

        if ($history === null) {
            // Paciente sin anamnesis (p. ej. creado por un seeder): se crea la fila para que el banner la lea.
            $clinicId = DB::table('patients')->where('id', $patientId)->value('clinic_id');
            if ($clinicId === null) {
                return;
            }
            DB::table('medical_histories')->insert([
                'clinic_id' => $clinicId, 'patient_id' => $patientId, 'conditions' => '[]',
                'normalized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $history = DB::table('medical_histories')->where('patient_id', $patientId)->lockForUpdate()->first();
        }

        $active = fn (string $table) => DB::table($table)
            ->where('patient_id', $patientId)
            ->where('status', ClinicalCatalog::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        $allergies = $active('patient_allergies');
        $allergyNames = $allergies
            ->reject(fn ($row): bool => $row->name === self::UNSPECIFIED_ALLERGY)
            ->map(fn ($row): string => $this->fullText($row))
            ->values()
            ->all();

        $hasAllergies = $allergies->isNotEmpty() ? true : ($history->has_allergies === null ? null : false);

        $medications = $active('patient_medications')->map(fn ($row): string => $this->fullText($row))->all();

        $diseases = $active('patient_systemic_diseases');
        $codes = $diseases->pluck('legacy_code')->filter()->unique()->values()->all();
        $other = $diseases->first(fn ($row): bool => $row->legacy_code === ClinicalCatalog::LEGACY_OTHER);
        // Si nunca hubo una fila «otra» (activa o archivada), la columna antigua no se toca.
        $everOther = DB::table('patient_systemic_diseases')->where('patient_id', $patientId)
            ->where('legacy_code', ClinicalCatalog::LEGACY_OTHER)->exists();
        $conditionsOther = match (true) {
            $other !== null => $other->name !== ClinicalCatalog::LEGACY_OTHER_NAME ? mb_substr($this->fullText($other), 0, 255) : null,
            $everOther => null,
            default => $history->conditions_other,
        };
        $illnesses = $diseases->whereNull('legacy_code')->map(fn ($row): string => $this->fullText($row))->all();

        DB::table('medical_histories')->where('id', $history->id)->update([
            'has_allergies' => $hasAllergies,
            'allergies' => $allergyNames === [] ? null : implode('; ', $allergyNames),
            'current_medications' => $medications === [] ? null : implode("\n", $medications),
            'conditions' => json_encode($codes),
            'conditions_other' => $conditionsOther,
            'current_illnesses' => $illnesses === [] ? null : implode("\n", $illnesses),
        ]);
    }

    /** Devuelve el texto completo de un registro copiado cuyo nombre se recortó a 100 caracteres. */
    private function fullText(object $row): string
    {
        $notes = (string) ($row->notes ?? '');

        return str_starts_with($notes, self::FULL_TEXT_PREFIX)
            ? mb_substr($notes, mb_strlen(self::FULL_TEXT_PREFIX))
            : (string) $row->name;
    }
}
