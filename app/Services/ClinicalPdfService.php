<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Models\ClinicalNoteDiagnosis;
use App\Models\DocumentTemplate;
use App\Models\Patient;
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

    public function download(Patient $patient, User $professional, DocumentKind $kind): Response
    {
        $template = $this->ensure((int) $patient->clinic_id, $kind);
        $filename = $this->filename($patient, $kind);

        return Pdf::loadView('pdf.clinical-document', [
            'title' => $template->name,
            'bodyHtml' => $this->fill($template->body, $this->variables($patient, $professional)),
            'allergies' => $kind === DocumentKind::Prescription ? $this->allergyLine($patient) : null,
            'legend' => self::LEGEND,
        ])->setPaper('a4')->download($filename);
    }

    public function html(Patient $patient, User $professional, DocumentKind $kind): string
    {
        $template = $this->ensure((int) $patient->clinic_id, $kind);

        return view('pdf.clinical-document', [
            'title' => $template->name,
            'bodyHtml' => $this->fill($template->body, $this->variables($patient, $professional)),
            'allergies' => $kind === DocumentKind::Prescription ? $this->allergyLine($patient) : null,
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
            'alergias' => $this->allergyLine($patient),
            'fecha' => ClinicClock::today()->format('d/m/Y'),
        ];
    }

    /** Alergias registradas (agente y severidad) para que el prescriptor las vea en la receta. */
    private function allergyLine(Patient $patient): string
    {
        $allergies = $patient->allergyAlerts();

        return $allergies === [] ? 'Sin alergias registradas' : implode('; ', $allergies);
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

    private function filename(Patient $patient, DocumentKind $kind): string
    {
        $record = preg_replace('/[^A-Za-z0-9\-]+/', '-', (string) $patient->clinical_record_number);
        $record = trim((string) $record, '-') ?: 'paciente';

        return $kind->filenamePrefix().'-'.$record.'.pdf';
    }
}
