<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Models\ClinicalNoteDiagnosis;
use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Support\ClinicClock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ClinicalPdfService
{
    public const LEGEND = 'Documento clínico interno. No es un comprobante de pago. Borrador — validar con la clínica y el odontólogo.';

    public function downloadPrescription(Prescription $prescription): Response
    {
        $prescription->loadMissing(['patient.clinic', 'items', 'dentist']);
        $patient = $prescription->patient;
        $snapshot = $prescription->prescriber_snapshot ?? [];
        $professional = $prescription->dentist;

        $filename = 'RX-'.preg_replace('/[^A-Za-z0-9\-]+/', '-', $prescription->number).'.pdf';

        return Pdf::loadView('pdf.clinical-document', [
            'title' => 'Receta médica '.$prescription->number,
            'bodyHtml' => $this->prescriptionBodyHtml($prescription, $patient, $snapshot, $professional),
            'legend' => self::LEGEND,
        ])->setPaper('a4')->download($filename);
    }

    public function download(Patient $patient, User $professional, DocumentKind $kind): Response
    {
        $template = $this->ensure((int) $patient->clinic_id, $kind);
        $filename = $this->filename($patient, $kind);

        return Pdf::loadView('pdf.clinical-document', [
            'title' => $template->name,
            'bodyHtml' => $this->fill($template->body, $this->variables($patient, $professional)),
            'legend' => self::LEGEND,
        ])->setPaper('a4')->download($filename);
    }

    public function html(Patient $patient, User $professional, DocumentKind $kind): string
    {
        $template = $this->ensure((int) $patient->clinic_id, $kind);

        return view('pdf.clinical-document', [
            'title' => $template->name,
            'bodyHtml' => $this->fill($template->body, $this->variables($patient, $professional)),
            'legend' => self::LEGEND,
        ])->render();
    }

    public function revise(DocumentTemplate $current, string $name, string $body): DocumentTemplate
    {
        Gate::authorize('update', $current);

        $name = trim($name);
        $body = trim($body);

        if ($name === '' || mb_strlen($name) > 120 || $body === '') {
            throw ValidationException::withMessages([
                'body' => 'La plantilla necesita nombre (máximo 120 caracteres) y texto.',
            ]);
        }

        return DB::transaction(function () use ($current, $name, $body): DocumentTemplate {
            $clinicId = (int) $current->clinic_id;
            $kind = $current->kind;
            $next = (int) DocumentTemplate::query()
                ->where('clinic_id', $clinicId)
                ->where('kind', $kind)
                ->max('version') + 1;

            DocumentTemplate::query()
                ->where('clinic_id', $clinicId)
                ->where('kind', $kind)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            return DocumentTemplate::query()->create([
                'clinic_id' => $clinicId,
                'kind' => $kind,
                'version' => $next,
                'name' => $name,
                'body' => $body,
                'is_active' => true,
            ]);
        });
    }

    private function ensure(int $clinicId, DocumentKind $kind): DocumentTemplate
    {
        $existing = DocumentTemplate::query()
            ->where('clinic_id', $clinicId)
            ->where('kind', $kind)
            ->where('is_active', true)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DocumentTemplate::query()->create([
            'clinic_id' => $clinicId,
            'kind' => $kind,
            'version' => 1,
            'name' => $kind->label(),
            'body' => $this->defaultBody($kind),
            'is_active' => true,
        ]);
    }

    private function defaultBody(DocumentKind $kind): string
    {
        $heading = match ($kind) {
            DocumentKind::Prescription => "Rp.\n\nFirma del profesional: _______________________",
            DocumentKind::Consent => "He recibido información sobre el procedimiento odontológico asociado al diagnóstico indicado. Pude hacer preguntas. Autorizo la atención en esta clínica.\n\nFirma del paciente: _______________________\nFirma del profesional: _______________________",
        };

        return <<<TEXT
Clínica: {{clinica}}
Paciente: {{paciente}}
Documento: {{documento}}
Profesional: {{profesional}}
CIE-10: {{cie10}}
Fecha (Lima): {{fecha}}

{$heading}
TEXT;
    }

    /**
     * @return array<string, string>
     */
    private function variables(Patient $patient, User $professional): array
    {
        $patient->loadMissing('clinic');

        return [
            'clinica' => $this->clinicLine($patient),
            'paciente' => $patient->full_name,
            'documento' => trim($patient->document_type->label().' '.$patient->document_number),
            'profesional' => $this->professionalLine($professional),
            'cie10' => $this->cie10Line($patient),
            'fecha' => ClinicClock::today()->format('d/m/Y'),
        ];
    }

    private function clinicLine(Patient $patient): string
    {
        $clinic = $patient->clinic;
        $name = $clinic->trade_name ?: 'Clínica';
        $extra = [];

        if (filled($clinic?->ruc)) {
            $extra[] = 'RUC '.$clinic->ruc;
        }

        if (filled($clinic?->fiscal_address)) {
            $extra[] = $clinic->fiscal_address;
        }

        if ($extra === []) {
            return $name;
        }

        return $name.' — '.implode(' — ', $extra);
    }

    private function professionalLine(User $user): string
    {
        $name = trim(($user->title_prefix ? $user->title_prefix.' ' : '').$user->name);
        $parts = [$name];

        if (filled($user->cop_number)) {
            $parts[] = 'COP '.$user->cop_number;
        }

        if (filled($user->rne_number)) {
            $parts[] = 'RNE '.$user->rne_number;
        }

        return implode(' · ', $parts);
    }

    private function cie10Line(Patient $patient): string
    {
        $rows = ClinicalNoteDiagnosis::query()
            ->where('patient_id', $patient->id)
            ->with('icd10')
            ->orderBy('id')
            ->get()
            ->unique('icd10_code');

        if ($rows->isEmpty()) {
            return 'Sin diagnóstico CIE-10 registrado';
        }

        return $rows->map(function (ClinicalNoteDiagnosis $diagnosis): string {
            $description = $diagnosis->icd10?->description;

            return $description !== null && $description !== ''
                ? $diagnosis->icd10_code.' '.$description
                : (string) $diagnosis->icd10_code;
        })->implode('; ');
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function fill(string $body, array $variables): string
    {
        $map = [];

        foreach ($variables as $key => $value) {
            $map['{{'.$key.'}}'] = e($value);
        }

        return nl2br(strtr(e($body), $map), false);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function prescriptionBodyHtml(Prescription $prescription, Patient $patient, array $snapshot, User $professional): string
    {
        $lines = [];
        $lines[] = e($this->clinicLine($patient));
        $lines[] = 'Paciente: '.e($patient->full_name);
        $lines[] = 'Documento: '.e(trim($patient->document_type->label().' '.$patient->document_number));
        $lines[] = 'N.° receta: '.e($prescription->number);
        $issued = $prescription->issued_on?->format('d/m/Y') ?? ClinicClock::today()->format('d/m/Y');
        $lines[] = 'Fecha (Lima): '.e($issued);

        $proName = (string) ($snapshot['name'] ?? $this->professionalLine($professional));
        $cop = $snapshot['cop'] ?? $professional->cop_number;
        $rne = $snapshot['rne'] ?? $professional->rne_number;
        $proParts = [$proName];
        if (filled($cop)) {
            $proParts[] = 'COP '.e((string) $cop);
        }
        if (filled($rne)) {
            $proParts[] = 'RNE '.e((string) $rne);
        }
        $lines[] = 'Profesional: '.implode(' · ', $proParts);

        $patient->loadMissing('medicalHistory');
        $history = $patient->medicalHistory;
        if ($history?->has_allergies === true) {
            $allergyText = filled($history->allergies)
                ? (string) $history->allergies
                : 'Registradas (revisar anamnesis)';
            $lines[] = 'ALERTA — Alergias: '.e($allergyText);
        }

        $lines[] = '';
        $lines[] = 'Rp./';

        foreach ($prescription->items as $item) {
            $part = '• '.e($item->drug_name);
            if (filled($item->presentation)) {
                $part .= ' ('.e($item->presentation).')';
            }
            $part .= ' — '.e($item->dose).' — '.e($item->frequency);
            if (filled($item->duration)) {
                $part .= ' — '.e($item->duration);
            }
            if (filled($item->quantity)) {
                $part .= ' — Cant.: '.e($item->quantity);
            }
            $lines[] = $part;
            if (filled($item->instructions)) {
                $lines[] = '  Indicaciones: '.e((string) $item->instructions);
            }
        }

        if (filled($prescription->notes)) {
            $lines[] = '';
            $lines[] = 'Observaciones: '.e((string) $prescription->notes);
        }

        $lines[] = '';
        $lines[] = 'Firma del profesional: _______________________';

        return nl2br(implode("\n", $lines), false);
    }

    private function filename(Patient $patient, DocumentKind $kind): string
    {
        $record = preg_replace('/[^A-Za-z0-9\-]+/', '-', (string) $patient->clinical_record_number);
        $record = trim((string) $record, '-') ?: 'paciente';

        return $kind->filenamePrefix().'-'.$record.'.pdf';
    }
}
