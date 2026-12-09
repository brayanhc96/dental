<?php

namespace App\Services;

use App\Enums\FileCategory;
use App\Enums\MediaCategory;
use App\Enums\OrthoApplianceType;
use App\Enums\OrthoCaseStatus;
use App\Enums\OrthoHygiene;
use App\Enums\RecallReason;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Appointment;
use App\Models\OrthoCase;
use App\Models\OrthoControl;
use App\Models\OrthoSettings;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\OrthoCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Ortodoncia (réplica funcional de DentalPin `orthodontics`): casos, controles mensuales con arcos y
 * procedimientos, «en boca ahora», máquina de estados explícita, próximo control calculado + recordatorio
 * (recall `ortho_review`), catálogos de chips por clínica, vínculo opcional a un plan de tratamiento y
 * fotos del caso en la galería del paciente. Aquí nunca se cobra ni se escribe dinero.
 */
final class OrthodonticsService
{
    public const INBOX_TABS = ['active', 'overdue', 'unscheduled', 'finished'];

    public function __construct(
        private readonly RecallService $recalls,
        private readonly MediaService $media,
        private readonly AuditLogger $audit,
    ) {}

    // ── Casos ──────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  appliance_type, start_date, estimated_months, professional_id, diagnosis_notes
     */
    public function createCase(Patient $patient, array $data, ?int $createdBy = null): OrthoCase
    {
        $data = $this->normalizeCase($data);
        $data['start_date'] ??= ClinicClock::today()->toDateString();

        $valid = Validator::make($data, [
            'appliance_type' => ['required', Rule::enum(OrthoApplianceType::class)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            ...$this->caseRules(),
        ], $this->messages())->validate();

        $this->assertProfessional($valid['professional_id'] ?? null);

        $case = OrthoCase::query()->create([
            'patient_id' => $patient->id,
            'appliance_type' => $valid['appliance_type'],
            'status' => OrthoCaseStatus::Active,
            'start_date' => $valid['start_date'],
            'estimated_months' => $valid['estimated_months'] ?? null,
            'professional_id' => $valid['professional_id'] ?? null,
            'diagnosis_notes' => $valid['diagnosis_notes'] ?? null,
            'created_by' => $createdBy,
        ]);

        $this->audit->log('ortho_case.created', $case, [], [
            'patient_id' => $patient->id,
            'appliance_type' => $case->appliance_type->value,
        ]);

        return $case;
    }

    /**
     * Edición parcial (solo las claves enviadas), como el PATCH de la referencia.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateCase(OrthoCase $case, array $data): OrthoCase
    {
        $data = array_intersect_key($this->normalizeCase($data), array_flip(['appliance_type', 'estimated_months', 'professional_id', 'diagnosis_notes']));

        $valid = Validator::make($data, [
            'appliance_type' => ['sometimes', 'required', Rule::enum(OrthoApplianceType::class)],
            ...$this->caseRules(),
        ], $this->messages())->validate();

        // Solo se valida si cambia: un ortodoncista ya asignado que dejó de estar activo no bloquea la edición.
        if (array_key_exists('professional_id', $valid) && (int) $valid['professional_id'] !== (int) $case->professional_id) {
            $this->assertProfessional($valid['professional_id']);
        }

        $old = $case->only(array_keys($valid));
        $case->forceFill($valid)->save();
        $this->audit->log('ortho_case.updated', $case, $this->redact($this->plain($old)), $this->redact($this->plain($case->only(array_keys($valid)))));

        return $case->refresh();
    }

    /**
     * Cambia el estado según la máquina explícita. Mismo estado = solo actualiza el motivo.
     * `finished_at` se marca al entrar a un estado terminal y nunca se borra; reabrir marca `reopened_at`.
     */
    public function changeStatus(OrthoCase $case, string $status, ?string $note = null): OrthoCase
    {
        $to = OrthoCaseStatus::tryFrom($status);
        if ($to === null) {
            throw new DomainRuleException('Elige un estado válido.', 'status');
        }

        $note = $this->clean($note);
        if ($note !== null && mb_strlen($note) > 2000) {
            throw new DomainRuleException('El motivo no puede superar 2000 caracteres.', 'status_note');
        }

        return DB::transaction(function () use ($case, $to, $note): OrthoCase {
            /** @var OrthoCase $locked */
            $locked = OrthoCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canMoveTo($to)) {
                throw new DomainRuleException('No se puede pasar el caso de «'.$from->label().'» a «'.$to->label().'».', 'status');
            }

            $changes = ['status' => $to, 'status_note' => $note];
            if ($to->isTerminal() && ! $from->isTerminal()) {
                $changes['finished_at'] = now();
            }
            if ($from === OrthoCaseStatus::Finished && $to === OrthoCaseStatus::Active) {
                $changes['reopened_at'] = now();
            }

            $previousFinishedAt = $locked->finished_at?->toIso8601String();
            $locked->forceFill($changes)->save();

            $this->audit->log('ortho_case.status_changed', $locked, [
                'status' => $from->value,
                'finished_at' => $previousFinishedAt,
            ], ['status' => $to->value, 'status_note' => $note === null ? null : '(texto clínico)']);

            return $locked;
        });
    }

    /** Caso derivado con plan vinculado: se sugiere (no se fuerza) cerrar el plan. */
    public function planCloseSuggested(OrthoCase $case): bool
    {
        return $case->status === OrthoCaseStatus::TransferredOut && $case->treatment_plan_id !== null;
    }

    /**
     * Mes «X de ~N» contado desde el inicio (1 en adelante), congelado en `finished_at` si el caso terminó.
     * Los controles no cuentan: un paciente derivado empieza a mitad y los meses sin control también cuentan.
     */
    public function monthIndex(OrthoCase $case, ?CarbonImmutable $today = null): int
    {
        $until = $case->status->isTerminal() && $case->finished_at !== null
            ? ClinicClock::toLocal($case->finished_at)
            : ($today ?? ClinicClock::today());
        $start = CarbonImmutable::parse($case->start_date->toDateString());

        $months = ($until->year - $start->year) * 12 + ($until->month - $start->month);
        if ($until->day < $start->day) {
            $months--;
        }

        return max(1, $months + 1);
    }

    /**
     * @return Collection<int, OrthoCase>
     */
    public function cases(?int $patientId = null, ?string $status = null): Collection
    {
        if ($status !== null && OrthoCaseStatus::tryFrom($status) === null) {
            throw new DomainRuleException('Estado desconocido.', 'status');
        }

        return OrthoCase::query()
            ->with(['patient', 'professional'])
            ->whereHas('patient')
            ->when($patientId !== null, fn ($q) => $q->where('patient_id', $patientId))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Estadísticas de controles por caso en una sola consulta: n.º de controles, último control y próximo control.
     *
     * @param  iterable<OrthoCase>  $cases
     * @return array<int, array{control_count: int, last_control_at: ?Carbon, next_due: ?CarbonImmutable}>
     */
    public function annotate(iterable $cases): array
    {
        $ids = [];
        foreach ($cases as $case) {
            $ids[] = $case->id;
        }

        $out = array_fill_keys($ids, ['control_count' => 0, 'last_control_at' => null, 'next_due' => null]);
        if ($ids === []) {
            return $out;
        }

        $controls = OrthoControl::query()
            ->whereIn('case_id', $ids)
            ->orderBy('performed_at')
            ->orderBy('id')
            ->get(['id', 'case_id', 'performed_at', 'next_control_weeks']);

        foreach ($controls as $control) {
            $out[$control->case_id]['control_count']++;
            $out[$control->case_id]['last_control_at'] = $control->performed_at;
            $out[$control->case_id]['next_due'] = $control->nextDue();
        }

        return $out;
    }

    /**
     * Pestañas de la bandeja: Activos (activo + en pausa), Control vencido, Sin próximo control y Finalizados
     * (finalizado + derivado).
     *
     * @param  Collection<int, OrthoCase>  $cases
     * @param  array<int, array{control_count: int, last_control_at: mixed, next_due: ?CarbonImmutable}>  $stats
     * @return Collection<int, OrthoCase>
     */
    public function filterInbox(Collection $cases, array $stats, string $tab, ?CarbonImmutable $today = null): Collection
    {
        $today ??= ClinicClock::today();

        return $cases->filter(function (OrthoCase $case) use ($stats, $tab, $today): bool {
            $open = ! $case->status->isTerminal();
            $due = $stats[$case->id]['next_due'] ?? null;

            return match ($tab) {
                'overdue' => $open && $due !== null && $due->lt($today),
                'unscheduled' => $open && $due === null,
                'finished' => ! $open,
                default => $open,
            };
        })->values();
    }

    // ── Controles ──────────────────────────────────────────────────────

    /**
     * Registra un control. Rechazado en casos finalizados o derivados. Un arco vacío deja el actual en boca.
     * Con semanas al próximo control (y caso no en pausa) crea o mueve el recordatorio `ortho_review`.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerControl(OrthoCase $case, array $data, ?int $performedBy = null): OrthoControl
    {
        $valid = $this->validateControl($case, $data, partial: false);

        return DB::transaction(function () use ($case, $valid, $performedBy): OrthoControl {
            /** @var OrthoCase $locked */
            $locked = OrthoCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            if ($locked->status->isTerminal()) {
                throw new DomainRuleException('No se pueden registrar controles en un caso '.mb_strtolower($locked->status->label()).'.');
            }

            /** @var OrthoControl $control */
            $control = OrthoControl::query()->create([
                'case_id' => $locked->id,
                'performed_at' => isset($valid['performed_at']) ? ClinicClock::fromLocal(...$this->splitLocal($valid['performed_at']))->utc() : now(),
                'performed_by' => $performedBy,
                'upper_wire' => $valid['upper_wire'] ?? null,
                'lower_wire' => $valid['lower_wire'] ?? null,
                'procedures' => $valid['procedures'] ?? [],
                'procedures_other' => $valid['procedures_other'] ?? null,
                'aligner_number' => $valid['aligner_number'] ?? null,
                'hygiene' => $valid['hygiene'] ?? null,
                'notes' => $valid['notes'] ?? null,
                'next_control_weeks' => $valid['next_control_weeks'] ?? null,
                'appointment_id' => $valid['appointment_id'] ?? null,
            ]);

            $wires = array_filter([
                'current_upper_wire' => $control->upper_wire,
                'current_lower_wire' => $control->lower_wire,
            ], fn ($wire) => $wire !== null);
            if ($wires !== []) {
                $locked->forceFill($wires)->save();
            }

            $due = $control->nextDue();
            if ($due !== null && $locked->status !== OrthoCaseStatus::Paused) {
                $this->recalls->create([
                    'patient_id' => $locked->patient_id,
                    'reason' => RecallReason::OrthoReview->value,
                    'due_month' => $due->startOfMonth()->toDateString(),
                    'due_date' => $due->toDateString(),
                    'reason_note' => 'Control de ortodoncia (caso #'.$locked->id.')',
                    'assigned_professional_id' => $locked->professional_id,
                ], $performedBy);
            }

            $this->audit->log('ortho_control.registered', $control, [], [
                'case_id' => $locked->id,
                'patient_id' => $locked->patient_id,
                'upper_wire' => $control->upper_wire,
                'lower_wire' => $control->lower_wire,
                'procedures' => $control->procedures,
                'next_due' => $due?->toDateString(),
            ]);

            return $control;
        });
    }

    /**
     * Corrige un control (solo las claves enviadas) y vuelve a derivar los arcos «en boca ahora»
     * desde el historial. No mueve el recordatorio (igual que la referencia).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateControl(OrthoControl $control, array $data): OrthoControl
    {
        /** @var OrthoCase $case */
        $case = OrthoCase::query()->findOrFail($control->case_id);
        $valid = $this->validateControl($case, $data, partial: true);
        unset($valid['performed_at']);

        return DB::transaction(function () use ($control, $case, $valid): OrthoControl {
            /** @var OrthoCase $locked */
            $locked = OrthoCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            $old = $control->only(array_keys($valid));
            $control->forceFill($valid)->save();
            $this->refreshCurrentWires($locked);
            $this->audit->log('ortho_control.updated', $control, $this->redact($this->plain($old)), $this->redact($this->plain($control->only(array_keys($valid)))));

            return $control->refresh();
        });
    }

    /** «En boca ahora» = el último control que fijó cada arcada (un control editado puede cambiarlo o quitarlo). */
    public function refreshCurrentWires(OrthoCase $case): void
    {
        $upper = $lower = null;
        $controls = OrthoControl::query()->where('case_id', $case->id)
            ->orderByDesc('performed_at')->orderByDesc('id')
            ->get(['upper_wire', 'lower_wire']);

        foreach ($controls as $control) {
            $upper ??= $control->upper_wire;
            $lower ??= $control->lower_wire;
            if ($upper !== null && $lower !== null) {
                break;
            }
        }

        $case->forceFill(['current_upper_wire' => $upper, 'current_lower_wire' => $lower])->save();
    }

    /**
     * @return Collection<int, OrthoControl>
     */
    public function controls(OrthoCase $case): Collection
    {
        return OrthoControl::query()->with(['performer', 'appointment'])
            ->where('case_id', $case->id)
            ->orderByDesc('performed_at')->orderByDesc('id')
            ->get();
    }

    /**
     * Citas futuras del paciente para vincular al control (como la referencia).
     *
     * @return Collection<int, Appointment>
     */
    public function upcomingAppointments(OrthoCase $case): Collection
    {
        return Appointment::query()
            ->where('patient_id', $case->patient_id)
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(20)
            ->get();
    }

    // ── Plan de tratamiento (vínculo opcional) ─────────────────────────

    public function linkPlan(OrthoCase $case, int $planId, int $itemId): OrthoCase
    {
        $plan = TreatmentPlan::query()->find($planId);
        if ($plan === null || (int) $plan->patient_id !== (int) $case->patient_id) {
            throw new DomainRuleException('Elige un plan de tratamiento de este paciente.', 'plan');
        }

        $itemOk = TreatmentPlanItem::query()->whereKey($itemId)->where('plan_id', $plan->id)->exists();
        if (! $itemOk) {
            throw new DomainRuleException('Elige un tratamiento de ese plan.', 'item');
        }

        $taken = OrthoCase::query()->where('treatment_plan_id', $plan->id)->whereKeyNot($case->id)->exists();
        if ($taken) {
            throw new DomainRuleException('Ese plan ya está vinculado a otro caso de ortodoncia.', 'plan');
        }

        try {
            $case->forceFill(['treatment_plan_id' => $plan->id, 'plan_item_id' => $itemId])->save();
        } catch (UniqueConstraintViolationException) {
            throw new DomainRuleException('Ese plan ya está vinculado a otro caso de ortodoncia.', 'plan');
        }

        $this->audit->log('ortho_case.plan_linked', $case, [], ['treatment_plan_id' => $plan->id, 'plan_item_id' => $itemId]);

        return $case->refresh();
    }

    public function unlinkPlan(OrthoCase $case): OrthoCase
    {
        $old = ['treatment_plan_id' => $case->treatment_plan_id, 'plan_item_id' => $case->plan_item_id];
        $case->forceFill(['treatment_plan_id' => null, 'plan_item_id' => null])->save();
        $this->audit->log('ortho_case.plan_unlinked', $case, $old, []);

        return $case->refresh();
    }

    // ── Fotos ──────────────────────────────────────────────────────────

    /**
     * Sube una foto a la galería del paciente (Foto · Antes y después · Avance, etiqueta «ortodoncia»)
     * y la vincula al caso.
     */
    public function addPhoto(OrthoCase $case, ?UploadedFile $file, ?int $uploadedBy = null): PatientFile
    {
        Validator::make(['photo' => $file], [
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
        ], [
            'photo.required' => 'Elige una foto.',
            'photo.mimes' => 'Sube una imagen JPG, PNG, WebP o GIF.',
            'photo.max' => 'La foto supera 10 MB.',
        ])->validate();

        /** @var UploadedFile $file */
        if (! str_starts_with((string) $file->getMimeType(), 'image/')) {
            throw new DomainRuleException('Sube una imagen JPG, PNG, WebP o GIF.', 'photo');
        }

        $classification = $this->media->classify(FileCategory::Photo, MediaCategory::Clinical->value, 'progress');
        $path = (string) $file->store('patients/'.$case->patient_id.'/files', 'local');

        try {
            return $this->savePhoto($case, $file, $path, $classification, $uploadedBy);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path); // sin archivo huérfano si falla la BD
            throw $e;
        }
    }

    /**
     * @param  array{media_category: ?string, media_subtype: ?string}  $classification
     */
    private function savePhoto(OrthoCase $case, UploadedFile $file, string $path, array $classification, ?int $uploadedBy): PatientFile
    {
        return DB::transaction(function () use ($case, $file, $path, $classification, $uploadedBy): PatientFile {
            /** @var PatientFile $record */
            $record = PatientFile::query()->create([
                'patient_id' => $case->patient_id,
                'category' => FileCategory::Photo->value,
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr((string) $file->getClientOriginalName(), 0, 200),
                'mime' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'uploaded_by' => $uploadedBy,
                'media_category' => $classification['media_category'],
                'media_subtype' => $classification['media_subtype'],
                'tags' => $this->media->normalizeTags(['ortodoncia']),
            ]);

            $this->media->afterUpload($record);
            $case->photos()->attach($record->id, ['attached_by' => $uploadedBy]);

            $this->audit->log('patient_file.uploaded', $record, [], ['patient_id' => $case->patient_id, 'category' => FileCategory::Photo->value]);
            $this->audit->log('ortho_case.photo_added', $case, [], ['patient_file_id' => $record->id]);

            return $record;
        });
    }

    // ── Catálogos de chips ─────────────────────────────────────────────

    /** Catálogos de la clínica; se siembran con los de la referencia la primera vez. */
    public function settings(): OrthoSettings
    {
        $settings = OrthoSettings::query()->first();
        if ($settings !== null) {
            return $settings;
        }

        try {
            return OrthoSettings::query()->create([
                'wires' => OrthoCatalog::WIRES,
                'procedures' => array_keys(OrthoCatalog::PROCEDURES),
            ]);
        } catch (UniqueConstraintViolationException) {
            return OrthoSettings::query()->firstOrFail();
        }
    }

    /**
     * Guarda los catálogos: uno por línea, sin vacíos ni repetidos, máximo 100. Un procedimiento escrito con
     * el nombre de uno del catálogo base se guarda con su clave; los demás tal cual (chips libres).
     *
     * @param  list<string>|string  $wires
     * @param  list<string>|string  $procedures
     */
    public function updateSettings(array|string $wires, array|string $procedures): OrthoSettings
    {
        $wireList = $this->lines($wires);
        $labels = array_change_key_case(array_flip(array_map('mb_strtolower', OrthoCatalog::PROCEDURES)));
        $procedureList = array_values(array_unique(array_map(
            fn (string $p) => $labels[mb_strtolower($p)] ?? $p,
            $this->lines($procedures),
        )));

        foreach ($wireList as $wire) {
            if (mb_strlen($wire) > 40) {
                throw new DomainRuleException('Cada arco puede tener hasta 40 caracteres («'.mb_substr($wire, 0, 40).'…»).', 'wires');
            }
        }
        foreach ($procedureList as $procedure) {
            if (mb_strlen($procedure) > 60) {
                throw new DomainRuleException('Cada procedimiento puede tener hasta 60 caracteres.', 'procedures');
            }
        }

        $settings = $this->settings();
        $old = ['wires' => $settings->wires, 'procedures' => $settings->procedures];
        $settings->forceFill(['wires' => $wireList, 'procedures' => $procedureList])->save();
        $this->audit->log('ortho_settings.updated', $settings, $old, ['wires' => $wireList, 'procedures' => $procedureList]);

        return $settings;
    }

    /**
     * Profesionales elegibles como ortodoncista: odontólogos activos de la clínica.
     *
     * @return Collection<int, User>
     */
    public function professionals(): Collection
    {
        return User::query()->role(UserRole::Dentist->value)->where('is_active', true)->orderBy('name')->get();
    }

    // ── Internos ───────────────────────────────────────────────────────

    /** @return array<string, list<string>> */
    private function caseRules(): array
    {
        return [
            'estimated_months' => ['nullable', 'integer', 'between:1,120'],
            'professional_id' => ['nullable', 'integer'],
            'diagnosis_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeCase(array $data): array
    {
        foreach (['estimated_months', 'professional_id', 'diagnosis_notes', 'start_date'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = is_string($data[$key]) ? $this->clean($data[$key]) : $data[$key];
            }
        }

        return $data;
    }

    private function assertProfessional(mixed $userId): void
    {
        if ($userId === null) {
            return;
        }

        $ok = User::query()->role(UserRole::Dentist->value)->where('is_active', true)->whereKey((int) $userId)->exists();
        if (! $ok) {
            throw new DomainRuleException('Elige un ortodoncista (odontólogo activo) de la clínica.', 'professional_id');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateControl(OrthoCase $case, array $data, bool $partial): array
    {
        $keys = ['performed_at', 'upper_wire', 'lower_wire', 'procedures', 'procedures_other', 'aligner_number', 'hygiene', 'notes', 'next_control_weeks', 'appointment_id'];
        $data = array_intersect_key($data, array_flip($keys));
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = $this->clean($value);
            }
        }
        if (array_key_exists('procedures', $data)) {
            $data['procedures'] = array_values(array_unique(array_filter(
                array_map(fn ($p) => is_string($p) ? trim($p) : $p, (array) ($data['procedures'] ?? [])),
                fn ($p) => $p !== '' && $p !== null,
            )));
        }

        $some = $partial ? ['sometimes'] : [];
        $valid = Validator::make($data, [
            'performed_at' => [...$some, 'nullable', 'date_format:Y-m-d\TH:i'],
            'upper_wire' => [...$some, 'nullable', 'string', 'max:40'],
            'lower_wire' => [...$some, 'nullable', 'string', 'max:40'],
            'procedures' => [...$some, 'array', 'max:50'],
            'procedures.*' => ['string', 'max:60'],
            'procedures_other' => [...$some, 'nullable', 'string', 'max:2000'],
            'aligner_number' => [...$some, 'nullable', 'integer', 'min:1', 'max:999'],
            'hygiene' => [...$some, 'nullable', Rule::enum(OrthoHygiene::class)],
            'notes' => [...$some, 'nullable', 'string', 'max:5000'],
            'next_control_weeks' => [...$some, 'nullable', 'integer', 'between:1,52'],
            'appointment_id' => [...$some, 'nullable', 'integer'],
        ], $this->messages())->validate();

        if (($valid['appointment_id'] ?? null) !== null) {
            $ok = Appointment::query()->whereKey((int) $valid['appointment_id'])->where('patient_id', $case->patient_id)->exists();
            if (! $ok) {
                throw new DomainRuleException('La cita no corresponde a este paciente.', 'appointment_id');
            }
            $valid['appointment_id'] = (int) $valid['appointment_id'];
        }

        return $valid;
    }

    /** @return array{0: string, 1: string} */
    private function splitLocal(string $value): array
    {
        [$date, $time] = explode('T', $value);

        return [$date, $time];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'appliance_type.required' => 'Elige el aparato.',
            'appliance_type.enum' => 'Elige un aparato válido.',
            'start_date.required' => 'Indica la fecha de inicio.',
            'start_date.date_format' => 'La fecha de inicio no es válida.',
            'estimated_months.integer' => 'Los meses estimados deben ser un número entero.',
            'estimated_months.between' => 'Los meses estimados van de 1 a 120.',
            'professional_id.integer' => 'Elige un ortodoncista válido.',
            'diagnosis_notes.max' => 'El diagnóstico no puede superar 5000 caracteres.',
            'performed_at.date_format' => 'La fecha del control no es válida.',
            'upper_wire.max' => 'El arco superior puede tener hasta 40 caracteres.',
            'lower_wire.max' => 'El arco inferior puede tener hasta 40 caracteres.',
            'procedures.max' => 'Máximo 50 procedimientos por control.',
            'procedures.*.max' => 'Cada procedimiento puede tener hasta 60 caracteres.',
            'procedures_other.max' => 'Otros procedimientos: máximo 2000 caracteres.',
            'aligner_number.integer' => 'El número de alineador debe ser un entero.',
            'aligner_number.min' => 'El número de alineador empieza en 1.',
            'aligner_number.max' => 'El número de alineador es demasiado alto.',
            'hygiene.enum' => 'Elige una higiene válida.',
            'notes.max' => 'Las observaciones no pueden superar 5000 caracteres.',
            'next_control_weeks.integer' => 'Las semanas deben ser un número entero.',
            'next_control_weeks.between' => 'El próximo control va de 1 a 52 semanas.',
            'appointment_id.integer' => 'Elige una cita válida.',
        ];
    }

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<string>|string  $value
     * @return list<string>
     */
    private function lines(array|string $value): array
    {
        $items = is_string($value) ? preg_split('/\R/u', $value) : $value;
        $items = array_map(fn ($item) => trim((string) $item), $items ?: []);

        return array_slice(array_values(array_unique(array_filter($items, fn (string $item) => $item !== ''))), 0, 100);
    }

    /**
     * El texto clínico libre no se copia a la auditoría (dato sensible): solo se indica que cambió.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function redact(array $values): array
    {
        foreach (['diagnosis_notes', 'notes', 'procedures_other', 'status_note'] as $key) {
            if (array_key_exists($key, $values) && $values[$key] !== null) {
                $values[$key] = '(texto clínico)';
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function plain(array $values): array
    {
        return array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v), $values);
    }
}
