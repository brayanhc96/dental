<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Enums\RecallPriority;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Models\Lead;
use App\Models\Patient;
use App\Models\Recall;
use App\Services\RecallService;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La única regla del módulo (réplica DentalPin `leads`): si el teléfono o correo ya es de un paciente
 * no archivado, NO se crea prospecto: se encola un seguimiento «Otro» para llamar hoy (vía RecallService,
 * que deduplica por paciente y motivo). Solo una persona nueva se vuelve prospecto.
 * Tanto el formulario público como el alta manual pasan por route().
 */
final class LeadIntakeService
{
    public const NOTE_CAP = 4000;

    private const NOTE_SEPARATOR = "\n\n---\n\n";

    private const IDENTITY_LABEL = 'Formulario web — enviado como';

    public function __construct(
        private readonly LeadMatching $matching,
        private readonly RecallService $recalls,
    ) {}

    /**
     * @param  array<string, mixed>  $data  campos ya validados
     * @return array{outcome: 'lead_created'|'recall_queued', lead: Lead|null, recalled_patients: Collection<int, Patient>}
     */
    public function route(int $clinicId, array $data, ?int $recommendedBy): array
    {
        return ClinicContext::run($clinicId, fn () => DB::transaction(function () use ($clinicId, $data, $recommendedBy): array {
            $matched = $this->matching->findMatchingPatients($data['phone'] ?? null, $data['email'] ?? null);

            if ($matched->isEmpty()) {
                return ['outcome' => 'lead_created', 'lead' => $this->createLead($clinicId, $data), 'recalled_patients' => collect()];
            }

            $note = self::composeNote($data);
            $today = ClinicClock::today()->toDateString();

            foreach ($matched as $patient) {
                // Mejora sobre la referencia (que lo deja como «known gap»): para un paciente que NO quiere
                // contacto se reutiliza su seguimiento «a revisar»; si no, cada envío apilaría otro. Un paciente
                // contactable siempre recibe un seguimiento pendiente para llamar hoy.
                $reviewing = ! $patient->do_not_contact ? null : Recall::query()
                    ->where('patient_id', $patient->id)
                    ->where('reason', RecallReason::Other->value)
                    ->where('status', RecallStatus::NeedsReview->value)
                    ->first();
                if ($reviewing !== null) {
                    $reviewing->forceFill([
                        'due_date' => $today,
                        'reason_note' => self::mergedNote($reviewing->reason_note, $note),
                    ])->save();

                    continue;
                }

                $existing = Recall::query()
                    ->where('patient_id', $patient->id)
                    ->where('reason', RecallReason::Other->value)
                    ->whereIn('status', array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active()))
                    ->first();

                $recall = $this->recalls->create([
                    'patient_id' => $patient->id,
                    'due_month' => $today,
                    'due_date' => $today, // «llamar hoy»
                    'reason' => RecallReason::Other->value,
                    'priority' => RecallPriority::High->value,
                    'reason_note' => self::mergedNote($existing?->reason_note, $note),
                    'assigned_professional_id' => null,
                ], $recommendedBy);

                // Paciente que no quiere ser contactado: a revisión, para que no se pierda en la lista por defecto.
                if ($patient->do_not_contact && $recall->status !== RecallStatus::NeedsReview) {
                    $recall->forceFill(['status' => RecallStatus::NeedsReview])->save();
                }
            }

            return ['outcome' => 'recall_queued', 'lead' => null, 'recalled_patients' => $matched];
        }));
    }

    /**
     * Encabezado con la identidad tal como se envió (primero, para que el tope nunca lo corte),
     * luego motivo y descripción literales. La disponibilidad no va a la nota (como la referencia).
     *
     * @param  array<string, mixed>  $data
     */
    public static function composeNote(array $data): string
    {
        $parts = [];
        $submitted = implode(' · ', array_filter(array_map(
            fn (string $f) => trim((string) ($data[$f] ?? '')),
            ['full_name', 'phone', 'email'],
        ), fn (string $v) => $v !== ''));

        if ($submitted !== '') {
            $parts[] = self::IDENTITY_LABEL.': '.$submitted;
        }
        foreach (['motive', 'description'] as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return mb_substr(implode("\n\n", $parts), 0, self::NOTE_CAP);
    }

    /** Añade el bloque al final sin sobrescribir; no lo repite ni pasa el tope. */
    public static function mergedNote(?string $existing, string $note): string
    {
        if ($existing === null || $existing === '') {
            return $note;
        }
        if ($note === '' || str_contains($existing, $note)) {
            return $existing;
        }
        if (mb_strlen($existing) + mb_strlen(self::NOTE_SEPARATOR) + mb_strlen($note) > self::NOTE_CAP) {
            return $existing;
        }

        return $existing.self::NOTE_SEPARATOR.$note;
    }

    /**
     * Único punto que inserta prospectos. El honeypot `website` nunca se guarda.
     *
     * @param  array<string, mixed>  $data
     */
    private function createLead(int $clinicId, array $data): Lead
    {
        $lead = new Lead([
            'full_name' => $data['full_name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'motive' => $data['motive'],
            'description' => $data['description'] ?? null,
            'availability_days' => Lead::canonicalDays($data['availability_days'] ?? null),
            'availability_slot' => $data['availability_slot'] ?? null,
            'status' => LeadStatus::New,
        ]);
        $lead->clinic_id = $clinicId;
        $lead->save();

        return $lead;
    }
}
