<?php

namespace App\Services\Import;

use App\Actions\Patients\CreatePatient;
use App\Enums\IdentityDocumentType;
use App\Enums\ImportJobStatus;
use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\ImportJob;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Importa pacientes desde Excel (.xlsx) o CSV (réplica de migration_import de DentalPin, adaptada a planillas).
 *
 * Ciclo: subir → vista previa (valida sin guardar nada) → confirmar → completado / error.
 * - Cada fila pasa las mismas reglas que el formulario de alta de pacientes.
 * - Filas con errores y documentos que ya existen se omiten y quedan como advertencias (como DentalPin).
 * - La importación corre en una sola transacción: si algo inesperado falla, no queda nada a medias.
 * - La clínica siempre sale de la sesión, nunca del archivo.
 */
final class PatientImportService
{
    public const MAX_ROWS = 2000;

    public const SAMPLE_SIZE = 10;

    /** Tope de advertencias guardadas (el resto solo se cuenta). */
    public const MAX_WARNINGS = 500;

    /** Cabecera normalizada → campo del paciente. */
    private const COLUMNS = [
        'tipo documento' => 'document_type',
        'tipo de documento' => 'document_type',
        'tipo doc' => 'document_type',
        'document type' => 'document_type',
        'documento' => 'document_number',
        'numero documento' => 'document_number',
        'numero de documento' => 'document_number',
        'nro documento' => 'document_number',
        'n documento' => 'document_number',
        'dni' => 'document_number',
        'document number' => 'document_number',
        'nombres' => 'first_names',
        'nombre' => 'first_names',
        'first names' => 'first_names',
        'first name' => 'first_names',
        'apellido paterno' => 'paternal_surname',
        'paternal surname' => 'paternal_surname',
        'last name' => 'paternal_surname',
        'apellido materno' => 'maternal_surname',
        'maternal surname' => 'maternal_surname',
        'fecha nacimiento' => 'birth_date',
        'fecha de nacimiento' => 'birth_date',
        'nacimiento' => 'birth_date',
        'birth date' => 'birth_date',
        'date of birth' => 'birth_date',
        'sexo' => 'sex',
        'genero' => 'sex',
        'sex' => 'sex',
        'gender' => 'sex',
        'celular' => 'phone',
        'telefono' => 'phone',
        'movil' => 'phone',
        'phone' => 'phone',
        'correo' => 'email',
        'correo electronico' => 'email',
        'email' => 'email',
        'direccion' => 'address',
        'address' => 'address',
        'distrito' => 'district',
        'district' => 'district',
        'ocupacion' => 'occupation',
        'occupation' => 'occupation',
        'apoderado' => 'guardian_name',
        'guardian' => 'guardian_name',
        'alias' => 'preferred_name',
        'como prefiere que le llamen' => 'preferred_name',
        'estado' => 'status',
        'status' => 'status',
    ];

    private const DOCUMENT_ALIASES = [
        'dni' => 'dni', '1' => 'dni',
        'ce' => 'ce', 'carne de extranjeria' => 'ce', 'carnet de extranjeria' => 'ce', '4' => 'ce',
        'pasaporte' => 'passport', 'passport' => 'passport', '7' => 'passport',
        'sin documento' => 'none', 'ninguno' => 'none', 'none' => 'none',
    ];

    private const SEX_ALIASES = [
        'f' => 'female', 'femenino' => 'female', 'mujer' => 'female', 'female' => 'female',
        'm' => 'male', 'masculino' => 'male', 'hombre' => 'male', 'male' => 'male',
        'otro' => 'other', 'other' => 'other',
        'no indicado' => 'unknown', 'unknown' => 'unknown',
    ];

    private const STATUS_ALIASES = [
        'activo' => 'active', 'active' => 'active',
        'prospecto' => 'prospect', 'prospect' => 'prospect',
    ];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly CreatePatient $createPatient,
        private readonly AuditLogger $audit,
    ) {}

    /** Guarda el archivo en disco privado y crea el trabajo en estado «Subido». */
    public function upload(UploadedFile $file, User $actor): ImportJob
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'csv');
        $path = $file->storeAs('imports/'.$actor->clinic_id, Str::uuid()->toString().'.'.$extension, 'local');

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }

        return ImportJob::query()->create([
            'clinic_id' => $actor->clinic_id,
            'created_by' => $actor->id,
            'entity_type' => 'patients',
            'status' => ImportJobStatus::Uploaded,
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'file_path' => $path,
            'file_size' => (int) $file->getSize(),
        ]);
    }

    /** Valida todas las filas sin guardar pacientes y deja conteos, advertencias y una muestra. */
    public function preview(ImportJob $job): ImportJob
    {
        $this->assertStatus($job, [ImportJobStatus::Uploaded, ImportJobStatus::Validated]);

        try {
            $analysis = $this->analyze($job);
        } catch (RuntimeException $e) {
            $job->update(['status' => ImportJobStatus::Failed, 'error' => $e->getMessage()]);
            $this->discardFile($job);

            return $job;
        }

        $job->update([
            'status' => ImportJobStatus::Validated,
            'total_rows' => $analysis['total'],
            'valid_rows' => count($analysis['valid']),
            'duplicate_rows' => $analysis['duplicates'],
            'error_rows' => $analysis['errors'],
            'warnings' => array_slice($analysis['warnings'], 0, self::MAX_WARNINGS),
            'preview_sample' => array_slice(array_map(fn (array $row) => $row['display'], $analysis['valid']), 0, self::SAMPLE_SIZE),
            'error' => null,
        ]);

        return $job;
    }

    /** Crea los pacientes válidos. Vuelve a validar el archivo (pudo cambiar la base entre la vista previa y la confirmación). */
    public function execute(ImportJob $job, User $actor): ImportJob
    {
        $this->assertStatus($job, [ImportJobStatus::Validated]);

        $job->update(['status' => ImportJobStatus::Executing, 'started_at' => now()]);

        try {
            $analysis = $this->analyze($job);

            $created = DB::transaction(function () use ($analysis, $actor): int {
                $count = 0;
                foreach ($analysis['valid'] as $row) {
                    $this->createPatient->execute($row['attributes'], [], $actor);
                    $count++;
                }

                return $count;
            });
        } catch (\Throwable $e) {
            $job->update([
                'status' => ImportJobStatus::Failed,
                'error' => $e instanceof RuntimeException || $e instanceof ValidationException
                    ? $e->getMessage()
                    : 'La importación falló y no se guardó ningún paciente. Revisa el archivo e inténtalo de nuevo.',
                'completed_at' => now(),
            ]);
            report($e);

            return $job;
        }

        $job->update([
            'status' => ImportJobStatus::Completed,
            'total_rows' => $analysis['total'],
            'valid_rows' => count($analysis['valid']),
            'duplicate_rows' => $analysis['duplicates'],
            'error_rows' => $analysis['errors'],
            'warnings' => array_slice($analysis['warnings'], 0, self::MAX_WARNINGS),
            'created_count' => $created,
            'completed_at' => now(),
        ]);

        $this->audit->log('patients.imported', $job, [], [
            'import_job_id' => $job->id,
            'created' => $created,
            'skipped' => $analysis['duplicates'] + $analysis['errors'],
        ]);

        // Ley 29733: no se guarda la planilla con datos personales una vez importada.
        $this->discardFile($job);

        return $job;
    }

    /** Descarta un trabajo que no se va a importar (borra el archivo subido). */
    public function cancel(ImportJob $job): void
    {
        $this->assertStatus($job, [ImportJobStatus::Uploaded, ImportJobStatus::Validated]);
        $this->discardFile($job);
        $job->update(['status' => ImportJobStatus::Failed, 'error' => 'Importación cancelada.']);
    }

    /**
     * @return array{
     *     total: int,
     *     duplicates: int,
     *     errors: int,
     *     valid: list<array{line: int, attributes: array<string, mixed>, display: array<string, string|null>}>,
     *     warnings: list<array{row: int, severity: string, code: string, message: string}>
     * }
     */
    private function analyze(ImportJob $job): array
    {
        if ($job->file_path === null || ! Storage::disk('local')->exists($job->file_path)) {
            throw new RuntimeException('El archivo ya no está disponible. Vuelve a subirlo.');
        }

        $rows = $this->reader->read(
            Storage::disk('local')->path($job->file_path),
            pathinfo($job->file_path, PATHINFO_EXTENSION),
        );

        $header = array_shift($rows) ?? [];
        $map = [];
        foreach ($header as $index => $title) {
            $field = self::COLUMNS[$this->normalize($title)] ?? null;
            if ($field !== null && ! in_array($field, $map, true)) {
                $map[$index] = $field;
            }
        }

        if (! in_array('first_names', $map, true) || ! in_array('paternal_surname', $map, true)) {
            throw new RuntimeException('Faltan columnas obligatorias en la cabecera: nombres y apellido paterno.');
        }

        $dataRows = array_filter($rows, fn (array $cells) => collect($cells)->contains(fn ($cell) => trim((string) $cell) !== ''));

        if ($dataRows === []) {
            throw new RuntimeException('El archivo no tiene filas de pacientes.');
        }

        if (count($dataRows) > self::MAX_ROWS) {
            throw new RuntimeException('El archivo supera el máximo de '.self::MAX_ROWS.' pacientes. Divídelo en varios archivos.');
        }

        $warnings = [];
        $valid = [];
        $duplicates = 0;
        $errors = 0;
        $seenDocuments = [];

        foreach ($dataRows as $offset => $cells) {
            $line = $offset + 2;
            $data = [];
            foreach ($map as $index => $field) {
                $data[$field] = trim((string) ($cells[$index] ?? ''));
            }

            [$attributes, $messages] = $this->validateRow($data);

            if ($messages !== []) {
                $errors++;
                $warnings[] = ['row' => $line, 'severity' => 'error', 'code' => 'invalid_row', 'message' => implode(' ', $messages)];

                continue;
            }

            $docKey = $attributes['document_number'] !== null ? $attributes['document_type'].':'.$attributes['document_number'] : null;

            if ($docKey !== null && isset($seenDocuments[$docKey])) {
                $errors++;
                $warnings[] = ['row' => $line, 'severity' => 'error', 'code' => 'duplicate_in_file', 'message' => 'El documento '.$attributes['document_number'].' ya aparece en la fila '.$seenDocuments[$docKey].' del archivo.'];

                continue;
            }

            if ($docKey !== null) {
                $seenDocuments[$docKey] = $line;

                $existing = Patient::query()
                    ->where('clinic_id', $job->clinic_id)
                    ->where('document_type', $attributes['document_type'])
                    ->where('document_number', $attributes['document_number'])
                    ->first();

                if ($existing !== null) {
                    $duplicates++;
                    $warnings[] = ['row' => $line, 'severity' => 'warning', 'code' => 'already_exists', 'message' => 'Ya existe: '.$existing->full_name.' ('.$existing->clinical_record_number.'). Se omite.'];

                    continue;
                }
            }

            $attributes['clinic_id'] = $job->clinic_id;

            $valid[] = [
                'line' => $line,
                'attributes' => $attributes,
                'display' => [
                    'fila' => (string) $line,
                    'documento' => $attributes['document_number'] !== null
                        ? IdentityDocumentType::from($attributes['document_type'])->label().' '.$attributes['document_number']
                        : 'Sin documento',
                    'nombre' => implode(' ', array_filter([$attributes['paternal_surname'], $attributes['maternal_surname']])).', '.$attributes['first_names'],
                    'nacimiento' => $attributes['birth_date'] !== null ? CarbonImmutable::parse($attributes['birth_date'])->format('d/m/Y') : null,
                    'celular' => $attributes['phone_e164'],
                    'estado' => PatientStatus::from($attributes['status'])->label(),
                ],
            ];
        }

        return ['total' => count($dataRows), 'duplicates' => $duplicates, 'errors' => $errors, 'valid' => $valid, 'warnings' => $warnings];
    }

    /**
     * Mismas reglas que el alta de pacientes (pages/patients/form). El consentimiento de datos no se inventa:
     * queda pendiente y se registra al editar la ficha.
     *
     * @param  array<string, string>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validateRow(array $data): array
    {
        $number = strtoupper(preg_replace('/\s+/', '', $data['document_number'] ?? '') ?? '');
        $typeRaw = $this->normalize($data['document_type'] ?? '');
        $type = $typeRaw === ''
            ? ($number === '' ? IdentityDocumentType::None->value : (preg_match('/^\d{8}$/', $number) ? IdentityDocumentType::Dni->value : ''))
            : (self::DOCUMENT_ALIASES[$typeRaw] ?? $typeRaw);

        $sexRaw = $this->normalize($data['sex'] ?? '');
        $statusRaw = $this->normalize($data['status'] ?? '');

        $input = [
            'document_type' => $type,
            'document_number' => $type === IdentityDocumentType::None->value ? '' : $number,
            'first_names' => $data['first_names'] ?? '',
            'paternal_surname' => $data['paternal_surname'] ?? '',
            'maternal_surname' => $data['maternal_surname'] ?? '',
            'birth_date' => $this->date($data['birth_date'] ?? ''),
            'sex' => $sexRaw === '' ? '' : (self::SEX_ALIASES[$sexRaw] ?? $sexRaw),
            'phone_e164' => $this->phone($data['phone'] ?? ''),
            'email' => $data['email'] ?? '',
            'guardian_name' => $data['guardian_name'] ?? '',
            'preferred_name' => $data['preferred_name'] ?? '',
            'address' => $data['address'] ?? '',
            'district' => $data['district'] ?? '',
            'occupation' => $data['occupation'] ?? '',
            'status' => $statusRaw === '' ? PatientStatus::Active->value : (self::STATUS_ALIASES[$statusRaw] ?? $statusRaw),
        ];

        $isMinor = function () use ($input): bool {
            if ($input['birth_date'] === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $input['birth_date'])) {
                return false;
            }

            return CarbonImmutable::parse($input['birth_date'], ClinicClock::timezone())->startOfDay()->diffInYears(ClinicClock::today()) < 18;
        };

        $validator = Validator::make($input, [
            'document_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'document_number' => [
                Rule::requiredIf(fn () => $input['document_type'] !== IdentityDocumentType::None->value),
                'nullable',
                'string',
                'max:15',
                function (string $attribute, mixed $value, \Closure $fail) use ($input): void {
                    if ($input['document_type'] === IdentityDocumentType::Dni->value && ! preg_match('/^\d{8}$/', (string) $value)) {
                        $fail('El DNI debe tener exactamente 8 dígitos.');
                    }
                },
            ],
            'first_names' => ['required', 'string', 'min:2', 'max:80'],
            'paternal_surname' => ['required', 'string', 'min:2', 'max:60'],
            'maternal_surname' => ['nullable', 'string', 'max:60'],
            'birth_date' => [
                Rule::requiredIf(fn () => $input['status'] !== PatientStatus::Prospect->value),
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:'.ClinicClock::today()->toDateString(),
            ],
            'sex' => ['nullable', Rule::enum(Sex::class)],
            'phone_e164' => ['nullable', 'regex:/^\+51\d{9}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'guardian_name' => [Rule::requiredIf($isMinor), 'nullable', 'string', 'max:150'],
            'preferred_name' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:80'],
            'occupation' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in([PatientStatus::Active->value, PatientStatus::Prospect->value])],
        ], [
            'document_type.required' => 'Indica el tipo de documento (DNI, CE, pasaporte o sin documento).',
            'document_type.enum' => 'Tipo de documento no reconocido (usa DNI, CE, pasaporte o sin documento).',
            'document_number.required' => 'Falta el número de documento.',
            'document_number.max' => 'El documento no puede tener más de 15 caracteres.',
            'first_names.required' => 'Faltan los nombres.',
            'first_names.min' => 'Los nombres deben tener al menos 2 letras.',
            'first_names.max' => 'Los nombres no pueden pasar de 80 caracteres.',
            'paternal_surname.required' => 'Falta el apellido paterno.',
            'paternal_surname.min' => 'El apellido paterno debe tener al menos 2 letras.',
            'paternal_surname.max' => 'El apellido paterno no puede pasar de 60 caracteres.',
            'maternal_surname.max' => 'El apellido materno no puede pasar de 60 caracteres.',
            'birth_date.required' => 'Falta la fecha de nacimiento (o marca el estado como prospecto).',
            'birth_date.date_format' => 'Fecha de nacimiento no válida (usa dd/mm/aaaa).',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'sex.enum' => 'Sexo no reconocido (usa F, M, otro o no indicado).',
            'phone_e164.regex' => 'Celular peruano no válido (9 dígitos).',
            'email.email' => 'Correo no válido.',
            'guardian_name.required' => 'Un menor de 18 años necesita apoderado.',
            'status.in' => 'Estado no reconocido (usa activo o prospecto).',
        ]);

        if ($validator->fails()) {
            return [[], array_values($validator->errors()->all())];
        }

        $nullable = fn (string $value): ?string => $value === '' ? null : $value;

        return [[
            'document_type' => $input['document_type'],
            'document_number' => $input['document_type'] === IdentityDocumentType::None->value ? null : $nullable($input['document_number']),
            'first_names' => $input['first_names'],
            'paternal_surname' => $input['paternal_surname'],
            'maternal_surname' => $nullable($input['maternal_surname']),
            'birth_date' => $nullable($input['birth_date']),
            'sex' => $nullable($input['sex']),
            'phone_e164' => $nullable($input['phone_e164']),
            'email' => $nullable($input['email']),
            'guardian_name' => $nullable($input['guardian_name']),
            'preferred_name' => $nullable($input['preferred_name']),
            'address' => $nullable($input['address']),
            'district' => $nullable($input['district']),
            'occupation' => $nullable($input['occupation']),
            'status' => $input['status'],
        ], []];
    }

    /** dd/mm/aaaa, aaaa-mm-dd o número de serie de Excel → aaaa-mm-dd; lo demás pasa tal cual para que falle la validación. */
    private function date(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        // Excel guarda fechas como días desde 30/12/1899. Rango razonable: 1900–2100.
        if (preg_match('/^\d{1,5}(\.0+)?$/', $value) && (int) $value >= 1 && (int) $value <= 73050) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }

        return $value;
    }

    /** Igual que el formulario: 9 dígitos → +51…; 51 + 9 dígitos → +51…; lo demás pasa tal cual para que falle. */
    private function phone(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($digits, '51') && strlen($digits) === 11) {
            return '+'.$digits;
        }

        if (strlen($digits) === 9) {
            return '+51'.$digits;
        }

        return $raw;
    }

    private function normalize(string $value): string
    {
        $value = Str::of(Str::ascii($value))->lower()->replace(['_', '.', '°', 'º'], ' ')->squish()->toString();

        return trim($value, ' :');
    }

    /**
     * @param  list<ImportJobStatus>  $allowed
     */
    private function assertStatus(ImportJob $job, array $allowed): void
    {
        if (! in_array($job->status, $allowed, true)) {
            throw new RuntimeException('Este archivo ya no se puede procesar (estado: '.$job->status->label().').');
        }
    }

    private function discardFile(ImportJob $job): void
    {
        if ($job->file_path !== null) {
            Storage::disk('local')->delete($job->file_path);
            $job->update(['file_path' => null]);
        }
    }
}
