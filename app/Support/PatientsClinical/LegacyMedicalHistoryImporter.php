<?php

namespace App\Support\PatientsClinical;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copia la anamnesis antigua (`medical_histories`) a las tablas normalizadas, sin borrar ni cambiar
 * las columnas antiguas. Idempotente: marca `normalized_at` y nunca procesa dos veces la misma fila.
 *
 * Usa el query builder (no Eloquent) a propósito: corre dentro de la migración, sin usuario ni clínica
 * en contexto, y el scope por clínica de los modelos no devolvería nada.
 */
final class LegacyMedicalHistoryImporter
{
    /** Textos de alergia que en realidad niegan tenerla. */
    private const NEGATION = '/^\s*(no|ninguna?s?|niega|no refiere|no conocidas?|nada|sin alergias?( conocidas?)?|n\/a|-+|—)\s*\.?\s*$/iu';

    public function importAll(): int
    {
        $count = 0;

        DB::table('medical_histories')->whereNull('normalized_at')->orderBy('id')
            ->select('id')
            ->chunkById(200, function ($rows) use (&$count): void {
                foreach ($rows as $row) {
                    $count += $this->importHistory((int) $row->id) ? 1 : 0;
                }
            });

        return $count;
    }

    /** Importa la anamnesis de un paciente si aún no se normalizó. Devuelve true si copió algo nuevo. */
    public function importPatient(int $patientId): bool
    {
        $id = DB::table('medical_histories')->where('patient_id', $patientId)->whereNull('normalized_at')->value('id');

        return $id !== null && $this->importHistory((int) $id);
    }

    private function importHistory(int $historyId): bool
    {
        return DB::transaction(function () use ($historyId): bool {
            $history = DB::table('medical_histories')->where('id', $historyId)->lockForUpdate()->first();

            if ($history === null || $history->normalized_at !== null) {
                return false;
            }

            $now = Carbon::now();
            $base = [
                'clinic_id' => $history->clinic_id,
                'patient_id' => $history->patient_id,
                'status' => ClinicalCatalog::STATUS_ACTIVE,
                'created_by' => $history->updated_by,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $this->importAllergies($history, $base);
            $this->importMedications($history, $base);
            $this->importDiseases($history, $base);

            DB::table('medical_histories')->where('id', $historyId)->update(['normalized_at' => $now]);

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function importAllergies(object $history, array $base): void
    {
        $text = trim((string) ($history->allergies ?? ''));

        if ($text !== '') {
            // Marcada «sin alergias» pero con texto (p. ej. «Ninguna»): se guarda archivada para no
            // convertirla en una alergia activa ni cambiar el banner; el texto no se pierde.
            $denied = $history->has_allergies !== null && ! (bool) $history->has_allergies;
            // Casilla sin marcar (null) y texto que niega («Ninguna», «No refiere»…): tampoco es una alergia.
            $negation = $history->has_allergies === null && preg_match(self::NEGATION, $text) === 1;

            if ($denied || $negation) {
                DB::table('patient_allergies')->insert([
                    ...$base,
                    ...$this->nameAndNotes($text),
                    'severity' => 'medium',
                    'status' => ClinicalCatalog::STATUS_ARCHIVED,
                ]);

                return;
            }

            // Un solo registro con el texto tal cual: así el banner sigue mostrando lo mismo.
            DB::table('patient_allergies')->insert([...$base, ...$this->nameAndNotes($text), 'severity' => 'medium']);

            return;
        }

        if ((bool) $history->has_allergies) {
            DB::table('patient_allergies')->insert([
                ...$base,
                'name' => LegacySync::UNSPECIFIED_ALLERGY,
                'severity' => 'medium',
                'notes' => 'Copiado de la anamnesis: marcada «tiene alergias» sin detalle.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function importMedications(object $history, array $base): void
    {
        foreach ($this->lines((string) ($history->current_medications ?? '')) as $line) {
            DB::table('patient_medications')->insert([...$base, ...$this->nameAndNotes($line)]);
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function importDiseases(object $history, array $base): void
    {
        $conditions = json_decode((string) ($history->conditions ?? '[]'), true);
        $conditions = is_array($conditions) ? array_values(array_unique(array_filter($conditions, 'is_string'))) : [];

        foreach ($conditions as $code) {
            if ($code === ClinicalCatalog::LEGACY_OTHER) {
                $other = trim((string) ($history->conditions_other ?? ''));
                DB::table('patient_systemic_diseases')->insert([
                    ...$base,
                    ...($other !== '' ? $this->nameAndNotes($other) : ['name' => ClinicalCatalog::LEGACY_OTHER_NAME]),
                    'type' => 'other',
                    'legacy_code' => ClinicalCatalog::LEGACY_OTHER,
                ]);

                continue;
            }

            $known = ClinicalCatalog::LEGACY_CONDITIONS[$code] ?? null;
            DB::table('patient_systemic_diseases')->insert([
                ...$base,
                'name' => $known['name'] ?? Str::limit($code, 100, ''),
                'type' => $known['type'] ?? 'other',
                'is_critical' => $known['critical'] ?? false,
                'legacy_code' => Str::limit($code, 30, ''),
            ]);
        }

        // Texto de «otra condición» sin la casilla «otra» marcada: se copia como enfermedad para no perderlo
        // (LegacySync conserva entonces la columna antigua tal cual).
        $orphan = trim((string) ($history->conditions_other ?? ''));
        if ($orphan !== '' && ! in_array(ClinicalCatalog::LEGACY_OTHER, $conditions, true)) {
            DB::table('patient_systemic_diseases')->insert([...$base, ...$this->nameAndNotes($orphan), 'type' => 'other']);
        }

        foreach ($this->lines((string) ($history->current_illnesses ?? '')) as $line) {
            DB::table('patient_systemic_diseases')->insert([...$base, ...$this->nameAndNotes($line)]);
        }
    }

    /**
     * Nombre de hasta 100 caracteres; si el texto es más largo se guarda completo en notas (no se pierde nada).
     *
     * @return array{name: string, notes: string|null}
     */
    private function nameAndNotes(string $text): array
    {
        $text = trim($text);

        return mb_strlen($text) > 100
            ? ['name' => rtrim(mb_substr($text, 0, 100)), 'notes' => LegacySync::FULL_TEXT_PREFIX.$text]
            : ['name' => $text, 'notes' => null];
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        $parts = preg_split('/\R+/u', trim($text)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $p): bool => $p !== ''));
    }
}
