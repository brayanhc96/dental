<?php

namespace App\Services\Leads;

use App\Actions\Patients\CreatePatient;
use App\Enums\LeadStatus;
use App\Enums\PatientStatus;
use App\Models\Lead;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Listado, edición y conversión de prospectos (réplica DentalPin `leads`). */
final class LeadService
{
    public function __construct(private readonly CreatePatient $createPatient) {}

    /**
     * Los descartados NO se ocultan por defecto (filas escondidas sin filtro visible confunden).
     *
     * @return LengthAwarePaginator<int, Lead>
     */
    public function list(?string $status = null, ?string $search = null, int $perPage = 20): LengthAwarePaginator
    {
        $term = trim((string) $search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        return Lead::query()
            ->when($status !== null && $status !== '' && LeadStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like)))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string, mixed>  $data  campos ya validados (semántica PATCH)
     */
    public function update(Lead $lead, array $data): Lead
    {
        if (array_key_exists('availability_days', $data)) {
            $data['availability_days'] = Lead::canonicalDays($data['availability_days']);
        }
        // Un prospecto convertido queda cerrado: reabrirlo permitiría convertirlo otra vez (paciente duplicado).
        if ($lead->status === LeadStatus::Converted || $lead->patient_id !== null) {
            throw ValidationException::withMessages(['status' => 'Esta solicitud ya se convirtió en paciente y no se puede editar.']);
        }
        if (($data['status'] ?? null) === LeadStatus::Converted->value) {
            throw ValidationException::withMessages(['status' => 'Para marcarlo como convertido, usa «Convertir en paciente».']);
        }

        $lead->fill($data)->save();

        return $lead->refresh();
    }

    /**
     * Crea el paciente con la acción de siempre (historia, número de HC, auditoría) y enlaza el prospecto.
     * El motivo y la disponibilidad nunca se copian a la ficha.
     *
     * @param  array{first_names: string, paternal_surname: string, maternal_surname?: string|null, document_type: string, document_number?: string|null, birth_date?: string|null, phone_e164?: string|null, email?: string|null}  $patientData
     * @return array{lead: Lead, patient: Patient}
     */
    public function convert(Lead $lead, array $patientData, User $actor): array
    {
        return DB::transaction(function () use ($lead, $patientData, $actor): array {
            $lead = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if ($lead->status === LeadStatus::Converted || $lead->patient_id !== null) {
                throw ValidationException::withMessages(['lead' => 'Esta solicitud ya se convirtió en paciente.']);
            }

            $birth = $patientData['birth_date'] ?? null;
            $patient = $this->createPatient->execute([
                'clinic_id' => $lead->clinic_id,
                'document_type' => $patientData['document_type'],
                'document_number' => $patientData['document_number'] ?? null,
                'first_names' => $patientData['first_names'],
                'paternal_surname' => $patientData['paternal_surname'],
                'maternal_surname' => ($patientData['maternal_surname'] ?? null) ?: null,
                'birth_date' => $birth ?: null,
                'phone_e164' => ($patientData['phone_e164'] ?? null) ?: null,
                'email' => ($patientData['email'] ?? null) ?: null,
                // Sin fecha de nacimiento queda como prospecto, igual que la ficha de pacientes.
                'status' => $birth ? PatientStatus::Active : PatientStatus::Prospect,
                'data_consent_at' => now(),
            ], [], $actor);

            $lead->forceFill([
                'patient_id' => $patient->id,
                'status' => LeadStatus::Converted,
                'converted_at' => now(),
            ])->save();

            return ['lead' => $lead->refresh(), 'patient' => $patient];
        });
    }

    /**
     * Separa un nombre completo en el primer espacio (sugerencia editable del cajón).
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), 2) ?: [''];

        return [$parts[0], $parts[1] ?? ''];
    }

    /** +51 y 9 dígitos si el teléfono parece celular peruano; si no, vacío para completar a mano. */
    public static function suggestedE164(string $phone): string
    {
        $key = LeadMatching::phoneKey($phone);

        return preg_match('/^9\d{8}$/', $key) === 1 ? '+51'.$key : '';
    }
}
