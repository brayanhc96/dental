<?php

namespace App\Services;

use App\Enums\ArcoRequestStatus;
use App\Enums\ArcoRequestType;
use App\Enums\DataBreachStatus;
use App\Enums\DocumentKind;
use App\Models\ArcoErasureLog;
use App\Models\ArcoRequest;
use App\Models\DataBreach;
use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\PrivacyConsent;
use App\Models\RetentionPolicy;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Protección de datos personales (Ley 29733 / ARCO), réplica funcional de DentalPin `gdpr`:
 * solicitudes con plazo, consentimientos append-only, políticas de retención, supresión parcial
 * (nunca borra al paciente) con bitácora, incidentes de seguridad y exportación de datos del titular.
 * Todo filtra por clínica (scope BelongsToClinic). Los eventos de la referencia se registran en AuditLog.
 */
class DataProtectionService
{
    /** Vocabulario cerrado de supresión → campos del paciente que se vacían. */
    public const ERASURE_FIELDS = [
        'email' => ['email', 'billing_email'],
        'phone' => ['phone_e164'],
        'identity' => ['document_number'],
    ];

    public const ERASURE_LABELS = [
        'email' => 'Correo electrónico',
        'phone' => 'Teléfono',
        'identity' => 'Documento de identidad',
    ];

    /** Igual que la referencia: la supresión solo toca la ficha del paciente, no notas, presupuestos ni archivos. */
    public const ERASURE_COVERAGE_NOTE = 'Solo se vacían datos de identidad de la ficha del paciente; notas clínicas, presupuestos, archivos y demás módulos no se tocan.';

    public function __construct(private readonly AuditLogger $audit) {}

    // ── Solicitudes ARCO ─────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRequest(array $data, ?int $userId = null): ArcoRequest
    {
        $valid = Validator::make($data, [
            'patient_id' => ['nullable', 'integer', Rule::exists('patients', 'id')->where('clinic_id', $this->clinicId())->whereNull('deleted_at')],
            'requester_name' => ['required', 'string', 'max:200'],
            'requester_email' => ['required', 'email', 'max:255'],
            'request_type' => ['required', Rule::enum(ArcoRequestType::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'patient_id' => 'paciente',
            'requester_name' => 'nombre del solicitante',
            'requester_email' => 'correo del solicitante',
            'request_type' => 'tipo de solicitud',
            'notes' => 'notas',
        ])->validate();

        $type = ArcoRequestType::from($valid['request_type']);
        $received = CarbonImmutable::now('UTC');

        $row = ArcoRequest::query()->create([
            'patient_id' => $valid['patient_id'] ?? null,
            'requester_name' => trim($valid['requester_name']),
            'requester_email' => trim($valid['requester_email']),
            'request_type' => $type,
            'status' => ArcoRequestStatus::Received,
            'received_at' => $received,
            'deadline_at' => $received->addDays($type->deadlineDays()),
            'notes' => filled($valid['notes'] ?? null) ? $valid['notes'] : null,
            'created_by' => $userId,
        ]);

        $this->audit->log('gdpr.request.created', $row, [], [
            'patient_id' => $row->patient_id,
            'request_type' => $type->value,
        ]);

        return $row;
    }

    /**
     * Cambia estado y/o notas. completed/rejected sellan resolved_at; volver a received lo limpia.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRequest(ArcoRequest $row, array $data, ?int $userId = null): ArcoRequest
    {
        $valid = Validator::make($data, [
            'status' => ['sometimes', 'required', Rule::enum(ArcoRequestStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [], ['status' => 'estado', 'notes' => 'notas'])->validate();

        $old = $row->status;

        if (array_key_exists('notes', $valid)) {
            $row->notes = filled($valid['notes']) ? $valid['notes'] : null;
        }

        if (array_key_exists('status', $valid)) {
            $new = ArcoRequestStatus::from($valid['status']);
            $row->status = $new;

            if ($new->isResolved()) {
                $row->resolved_at = Carbon::now('UTC');
            } else {
                // Reabrir (recibida o en trámite) limpia la resolución: la referencia solo lo hace con «recibida».
                $row->resolved_at = null;
            }
        }

        $row->save();

        if ($row->status !== $old) {
            $this->audit->log('gdpr.request.status_changed', $row, ['status' => $old->value], [
                'status' => $row->status->value,
                'changed_by' => $userId,
            ]);
        }

        return $row;
    }

    // ── Consentimientos ──────────────────────────────────────────────

    /**
     * Registra un otorgamiento o un retiro como una fila nueva (nunca modifica las anteriores).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordConsent(array $data, ?int $userId = null): PrivacyConsent
    {
        $valid = Validator::make($data, [
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->where('clinic_id', $this->clinicId())->whereNull('deleted_at')],
            'purpose' => ['required', 'string', 'max:100'],
            'granted' => ['required', 'boolean'],
            'provided_text' => ['nullable', 'string', 'max:4000'],
            'document_template_id' => ['nullable', 'integer'],
        ], [], [
            'patient_id' => 'paciente',
            'purpose' => 'finalidad',
            'granted' => 'decisión',
            'provided_text' => 'texto mostrado al titular',
        ])->validate();

        $text = filled($valid['provided_text'] ?? null) ? $valid['provided_text'] : null;
        $template = null;

        if (filled($valid['document_template_id'] ?? null)) {
            $template = DocumentTemplate::query()
                ->where('kind', DocumentKind::Consent->value)
                ->where('is_active', true)
                ->find((int) $valid['document_template_id']);

            Validator::make(['document_template_id' => $template?->id], ['document_template_id' => ['required']], [
                'document_template_id.required' => 'La plantilla elegida no existe o no está activa.',
            ])->validate();

            // Texto literal de la plantilla en ese momento (para resolver disputas aunque la plantilla cambie).
            $text = $template?->body;
        }

        $granted = (bool) $valid['granted'];
        $now = CarbonImmutable::now('UTC');

        $row = PrivacyConsent::query()->create([
            'patient_id' => (int) $valid['patient_id'],
            'purpose' => trim($valid['purpose']),
            'granted' => $granted,
            'provided_text' => $text,
            'document_template_id' => $template?->id,
            'document_template_version' => $template?->version,
            'granted_at' => $granted ? $now : null,
            'withdrawn_at' => $granted ? null : $now,
            'recorded_by' => $userId,
        ]);

        $this->audit->log($granted ? 'gdpr.consent.granted' : 'gdpr.consent.withdrawn', $row, [], [
            'patient_id' => $row->patient_id,
            'purpose' => $row->purpose,
        ]);

        return $row;
    }

    /**
     * Estado vigente por finalidad: la última fila de cada (paciente, finalidad).
     *
     * @return Collection<int, PrivacyConsent>
     */
    public function currentConsents(Patient $patient): Collection
    {
        return PrivacyConsent::query()
            ->where('patient_id', $patient->id)
            ->orderByDesc('id')
            ->get()
            ->unique('purpose')
            ->values();
    }

    // ── Políticas de retención ───────────────────────────────────────

    /**
     * @return Collection<int, RetentionPolicy>
     */
    public function activePolicies(): Collection
    {
        return RetentionPolicy::query()->where('is_active', true)->orderBy('data_category')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPolicy(array $data): RetentionPolicy
    {
        $valid = Validator::make($data, [
            'data_category' => ['required', 'string', 'max:100'],
            'retention_years' => ['required', 'integer', 'min:0', 'max:200'],
            'legal_hold_until' => ['nullable', 'date'],
        ], [], $this->policyAttributes())->validate();

        // Una sola política activa por categoría: con dos, una permisiva podría anular un bloqueo legal.
        if (RetentionPolicy::query()->where('is_active', true)->where('data_category', trim($valid['data_category']))->exists()) {
            throw ValidationException::withMessages(['data_category' => 'Ya hay una política activa para esa categoría: edítala.']);
        }

        $row = RetentionPolicy::query()->create([
            'data_category' => trim($valid['data_category']),
            'retention_years' => (int) $valid['retention_years'],
            'legal_hold_until' => filled($valid['legal_hold_until'] ?? null) ? $valid['legal_hold_until'] : null,
            'is_active' => true,
        ]);

        $this->audit->log('gdpr.retention.created', $row, [], $row->only(['data_category', 'retention_years']));

        return $row;
    }

    /**
     * Solo se editan políticas activas (como la referencia). Desactivar la saca del listado.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePolicy(RetentionPolicy $row, array $data): RetentionPolicy
    {
        abort_unless($row->is_active, 404);

        $valid = Validator::make($data, [
            'retention_years' => ['sometimes', 'required', 'integer', 'min:0', 'max:200'],
            'legal_hold_until' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], $this->policyAttributes())->validate();

        $old = $row->only(['retention_years', 'legal_hold_until', 'is_active']);

        if (array_key_exists('legal_hold_until', $valid) && ! filled($valid['legal_hold_until'])) {
            $valid['legal_hold_until'] = null;
        }

        $row->fill($valid)->save();

        $this->audit->log('gdpr.retention.updated', $row, $this->jsonable($old), $this->jsonable($row->only(array_keys($old))));

        return $row;
    }

    public function deletePolicy(RetentionPolicy $row): void
    {
        $this->audit->log('gdpr.retention.deleted', $row, $row->only(['data_category', 'retention_years']));
        $row->delete();
    }

    // ── Supresión parcial ────────────────────────────────────────────

    /**
     * Divide las categorías pedidas en suprimibles y conservadas. Suprimible solo si tiene política activa,
     * el bloqueo legal ya pasó y la ventana de años (desde la última modificación del paciente) también.
     *
     * @param  list<string>  $categories
     * @return array{0: list<string>, 1: list<string>}
     */
    public function erasureEligible(array $categories, CarbonImmutable $anchor): array
    {
        $today = ClinicClock::today();
        $policies = $this->activePolicies()->keyBy('data_category');
        $erasable = [];
        $retained = [];

        foreach ($categories as $category) {
            $policy = $policies->get($category);

            if ($policy === null || ! array_key_exists($category, self::ERASURE_FIELDS)) {
                $retained[] = $category;

                continue;
            }

            // Fechas puras: se comparan como Y-m-d para no mezclar zonas horarias.
            $legalExpired = $policy->legal_hold_until === null || $policy->legal_hold_until->format('Y-m-d') < $today->format('Y-m-d');
            $ageExpired = $policy->retention_years === 0
                || $anchor->startOfDay()->diffInDays($today) >= $policy->retention_years * 365;

            if ($legalExpired && $ageExpired) {
                $erasable[] = $category;
            } else {
                $retained[] = $category;
            }
        }

        return [$erasable, $retained];
    }

    /**
     * Ejecuta la supresión parcial. Devuelve null si el paciente no es de la clínica (nada se escribe).
     *
     * @param  array<string, mixed>  $data  patient_id, categories[], rationale, request_id
     * @return ?array{log: ArcoErasureLog, erased: list<string>, retained: list<string>, coverage_note: string}
     */
    public function executeErasure(array $data, ?int $userId = null): ?array
    {
        $valid = Validator::make($data, [
            'patient_id' => ['required', 'integer'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', Rule::in(array_keys(self::ERASURE_FIELDS))],
            'rationale' => ['nullable', 'string', 'max:2000'],
            'request_id' => ['nullable', 'integer'],
        ], [], [
            'patient_id' => 'paciente',
            'categories' => 'categorías',
            'categories.*' => 'categoría',
            'rationale' => 'motivo',
        ])->validate();

        $patient = Patient::query()->find((int) $valid['patient_id']);

        if ($patient === null) {
            return null;
        }

        $requestId = filled($valid['request_id'] ?? null) && ArcoRequest::query()->whereKey((int) $valid['request_id'])->where('patient_id', $patient->id)->exists()
            ? (int) $valid['request_id'] : null;

        /** @var list<string> $categories */
        $categories = array_values(array_unique($valid['categories']));
        $anchor = CarbonImmutable::parse($patient->updated_at ?? ClinicClock::now())->setTimezone(ClinicClock::timezone());
        [$erasable, $retained] = $this->erasureEligible($categories, $anchor);

        $log = DB::transaction(function () use ($patient, $erasable, $retained, $valid, $requestId, $userId) {
            $blanked = [];

            foreach ($erasable as $category) {
                foreach (self::ERASURE_FIELDS[$category] as $field) {
                    if (! array_key_exists($field, $blanked)) {
                        $patient->setAttribute($field, null);
                        $blanked[$field] = $category;
                    }
                }
            }

            if ($blanked !== []) {
                $patient->save();
            }

            return ArcoErasureLog::query()->create([
                'patient_id' => $patient->id,
                'request_id' => $requestId,
                'erased_categories' => $erasable,
                'retained_categories' => $retained,
                'fields_blanked' => $blanked === [] ? null : $blanked,
                'rationale' => filled($valid['rationale'] ?? null) ? $valid['rationale'] : null,
                'executed_at' => CarbonImmutable::now('UTC'),
                'executed_by' => $userId,
            ]);
        });

        // Solo nombres de campos y categorías: los valores borrados nunca pasan a la auditoría.
        $this->audit->log('gdpr.erasure.executed', $patient, [], [
            'erasure_log_id' => $log->id,
            'request_id' => $requestId,
            'erased_categories' => $erasable,
            'retained_categories' => $retained,
        ]);

        return ['log' => $log, 'erased' => $erasable, 'retained' => $retained, 'coverage_note' => self::ERASURE_COVERAGE_NOTE];
    }

    // ── Incidentes de seguridad ──────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBreach(array $data, ?int $userId = null): DataBreach
    {
        $valid = Validator::make($data, [
            'occurred_at' => ['nullable', 'date'],
            'description' => ['required', 'string', 'max:4000'],
            'data_involved' => ['present', 'array'],
            'data_involved.*' => ['string', 'max:100'],
            'affected_people' => ['nullable', 'integer', 'min:0'],
        ], [], [
            'occurred_at' => 'fecha del incidente',
            'description' => 'descripción',
            'data_involved' => 'datos involucrados',
            'affected_people' => 'personas afectadas',
        ])->validate();

        $row = DataBreach::query()->create([
            'occurred_at' => filled($valid['occurred_at'] ?? null)
                ? CarbonImmutable::parse($valid['occurred_at'], ClinicClock::timezone())->utc()
                : CarbonImmutable::now('UTC'),
            'description' => $valid['description'],
            'data_involved' => array_values(array_filter(array_map('trim', $valid['data_involved']), fn (string $v): bool => $v !== '')),
            'affected_people' => filled($valid['affected_people'] ?? null) ? (int) $valid['affected_people'] : null,
            'status' => DataBreachStatus::UnderReview,
            'reported' => false,
            'created_by' => $userId,
        ]);

        $this->audit->log('gdpr.breach.reported', $row, [], ['affected_people' => $row->affected_people]);

        return $row;
    }

    /**
     * Pasar a «comunicado» sella la fecha de comunicación a la autoridad (si falta) y marca reported.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateBreach(DataBreach $row, array $data): DataBreach
    {
        $valid = Validator::make($data, [
            'status' => ['sometimes', 'required', Rule::enum(DataBreachStatus::class)],
            'notified_authority_at' => ['sometimes', 'nullable', 'date'],
        ], [], ['status' => 'estado', 'notified_authority_at' => 'fecha de comunicación'])->validate();

        $old = $row->status;

        if (array_key_exists('notified_authority_at', $valid)) {
            $row->notified_authority_at = filled($valid['notified_authority_at'])
                ? Carbon::parse($valid['notified_authority_at'], ClinicClock::timezone())->utc()
                : null;
        }

        if (array_key_exists('status', $valid)) {
            $row->status = DataBreachStatus::from($valid['status']);
        }

        if ($row->status === DataBreachStatus::Reported) {
            $row->notified_authority_at ??= Carbon::now('UTC');
            $row->reported = true;
        }

        $row->save();

        if ($row->status !== $old) {
            $this->audit->log('gdpr.breach.status_changed', $row, ['status' => $old->value], ['status' => $row->status->value]);
        }

        return $row;
    }

    // ── Exportación (portabilidad / acceso) ──────────────────────────

    /**
     * Instantánea legible por máquina: identidad + consentimientos + solicitudes, como la referencia.
     *
     * @return array<string, mixed>
     */
    public function export(Patient $patient): array
    {
        $iso = fn ($value) => $value === null ? null : CarbonImmutable::parse($value)->utc()->toIso8601String();

        $payload = [
            'patient_id' => $patient->id,
            'clinic_id' => $patient->clinic_id,
            'generated_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'data' => [
                'identity' => [
                    'clinical_record_number' => $patient->clinical_record_number,
                    'first_names' => $patient->first_names,
                    'paternal_surname' => $patient->paternal_surname,
                    'maternal_surname' => $patient->maternal_surname,
                    'document_type' => $patient->document_type->value,
                    'document_number' => $patient->document_number,
                    'birth_date' => $patient->birth_date?->format('Y-m-d'),
                    'sex' => $patient->sex?->value,
                    'phone' => $patient->phone_e164,
                    'email' => $patient->email,
                    'address' => $patient->address,
                ],
                'consents' => PrivacyConsent::query()->where('patient_id', $patient->id)->orderBy('id')->get()
                    ->map(fn (PrivacyConsent $c) => [
                        'purpose' => $c->purpose,
                        'granted' => $c->granted,
                        'granted_at' => $iso($c->granted_at),
                        'withdrawn_at' => $iso($c->withdrawn_at),
                    ])->all(),
                'requests' => ArcoRequest::query()->where('patient_id', $patient->id)->orderBy('id')->get()
                    ->map(fn (ArcoRequest $r) => [
                        'request_type' => $r->request_type->value,
                        'status' => $r->status->value,
                        'received_at' => $iso($r->received_at),
                        'resolved_at' => $iso($r->resolved_at),
                    ])->all(),
            ],
        ];

        $this->audit->log('gdpr.data.exported', $patient);

        return $payload;
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function clinicId(): int
    {
        return (int) auth()->user()?->getAttribute('clinic_id');
    }

    /**
     * @return array<string, string>
     */
    private function policyAttributes(): array
    {
        return [
            'data_category' => 'categoría de datos',
            'retention_years' => 'años de conservación',
            'legal_hold_until' => 'bloqueo legal hasta',
            'is_active' => 'activa',
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function jsonable(array $values): array
    {
        return array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $values);
    }
}
