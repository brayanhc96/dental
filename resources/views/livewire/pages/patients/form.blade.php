<?php

use App\Actions\Patients\CreatePatient;
use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public ?int $patientId = null;

    public string $document_type = 'dni';

    public string $document_number = '';

    public string $first_names = '';

    public string $paternal_surname = '';

    public string $maternal_surname = '';

    public string $birth_date = '';

    public string $sex = '';

    public string $phone_e164 = '';

    public string $email = '';

    public bool $email_opt_in = true;

    public string $guardian_name = '';

    public string $preferred_name = '';

    public string $address = '';

    public string $district = '';

    public string $occupation = '';

    public string $status = 'active';

    public bool $data_consent = false;

    public function mount(?Patient $patient = null): void
    {
        if (! $patient instanceof Patient || ! $patient->exists) {
            $this->authorize('create', Patient::class);

            return;
        }

        $this->authorize('update', $patient);

        $this->patientId = $patient->id;
        $this->document_type = $patient->document_type->value;
        $this->document_number = $patient->document_number ?? '';
        $this->first_names = $patient->first_names;
        $this->paternal_surname = $patient->paternal_surname;
        $this->maternal_surname = $patient->maternal_surname ?? '';
        $this->birth_date = $patient->birth_date?->toDateString() ?? '';
        $this->sex = $patient->sex?->value ?? '';
        $this->phone_e164 = $patient->phone_e164 ?? '';
        $this->email = $patient->email ?? '';
        $this->email_opt_in = (bool) $patient->email_opt_in;
        $this->guardian_name = $patient->guardian_name ?? '';
        $this->preferred_name = $patient->preferred_name ?? '';
        $this->address = $patient->address ?? '';
        $this->district = $patient->district ?? '';
        $this->occupation = $patient->occupation ?? '';
        $this->status = $patient->status->value;
        $this->data_consent = $patient->data_consent_at !== null;
    }

    public function save(CreatePatient $create): void
    {
        $phone = $this->normalizePhone($this->phone_e164);
        $this->phone_e164 = $phone ?? '';
        $this->document_number = strtoupper(preg_replace('/\s+/', '', $this->document_number) ?? '');

        $validated = $this->validate([
            'document_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'document_number' => [
                Rule::requiredIf(fn () => $this->document_type !== IdentityDocumentType::None->value),
                'nullable',
                'string',
                'max:15',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->document_type === IdentityDocumentType::Dni->value && ! preg_match('/^\d{8}$/', (string) $value)) {
                        $fail('El DNI debe tener exactamente 8 dígitos.');
                    }
                },
            ],
            'first_names' => ['required', 'string', 'min:2', 'max:80'],
            'paternal_surname' => ['required', 'string', 'min:2', 'max:60'],
            'maternal_surname' => ['nullable', 'string', 'max:60'],
            'birth_date' => [
                Rule::requiredIf(fn () => $this->status !== PatientStatus::Prospect->value),
                'nullable',
                'date',
                'before_or_equal:'.ClinicClock::today()->toDateString(),
            ],
            'sex' => ['nullable', Rule::enum(Sex::class)],
            'phone_e164' => ['nullable', 'regex:/^\+51\d{9}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'guardian_name' => [Rule::requiredIf(fn () => $this->isMinor()), 'nullable', 'string', 'max:150'],
            'preferred_name' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:80'],
            'occupation' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::enum(PatientStatus::class)],
            'data_consent' => ['accepted'],
        ], [
            'document_number.required' => 'Ingresa el número de documento.',
            'first_names.required' => 'Escribe los nombres.',
            'paternal_surname.required' => 'Escribe el apellido paterno.',
            'birth_date.required' => 'Indica la fecha de nacimiento.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'phone_e164.regex' => 'Ingresa un celular peruano válido (9 dígitos).',
            'email.email' => 'Ingresa un correo válido.',
            'guardian_name.required' => 'Un menor de 18 años necesita apoderado.',
            'data_consent.accepted' => 'Acepta el consentimiento para guardar los datos del paciente.',
        ]);

        $attributes = [
            'document_type' => $validated['document_type'],
            'document_number' => $this->document_type === IdentityDocumentType::None->value ? null : ($validated['document_number'] ?: null),
            'first_names' => $validated['first_names'],
            'paternal_surname' => $validated['paternal_surname'],
            'maternal_surname' => $validated['maternal_surname'] ?: null,
            'birth_date' => $validated['birth_date'] ?: null,
            'sex' => $validated['sex'] ?: null,
            'phone_e164' => $validated['phone_e164'] ?: null,
            'email' => $validated['email'] ?: null,
            'email_opt_in' => $this->email_opt_in,
            'guardian_name' => $validated['guardian_name'] ?: null,
            'preferred_name' => $validated['preferred_name'] ?: null,
            'address' => $validated['address'] ?: null,
            'district' => $validated['district'] ?: null,
            'occupation' => $validated['occupation'] ?: null,
            'status' => $validated['status'],
        ];

        if ($this->patientId !== null) {
            $patient = Patient::query()->findOrFail($this->patientId);
            $this->authorize('update', $patient);
            $this->assertUniqueDocument($patient);

            if ($patient->data_consent_at === null) {
                $attributes['data_consent_at'] = now();
            }

            $patient->update($attributes);
        } else {
            $this->authorize('create', Patient::class);
            $attributes['data_consent_at'] = now();
            $patient = $create->execute($attributes);
        }

        $this->redirect(route('patients.show', $patient), navigate: true);
    }

    public function isMinor(): bool
    {
        if ($this->birth_date === '') {
            return false;
        }

        $birth = \Carbon\CarbonImmutable::parse($this->birth_date, ClinicClock::timezone())->startOfDay();

        return $birth->diffInYears(ClinicClock::today()) < 18;
    }

    private function normalizePhone(string $raw): ?string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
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

    private function assertUniqueDocument(Patient $patient): void
    {
        if ($this->document_number === '' || $this->document_type === IdentityDocumentType::None->value) {
            return;
        }

        $existing = Patient::query()
            ->where('document_type', $this->document_type)
            ->where('document_number', $this->document_number)
            ->whereKeyNot($patient->id)
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'document_number' => "Ya existe un paciente con este documento: {$existing->full_name} ({$existing->clinical_record_number}).",
            ]);
        }
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$patientId ? 'Editar paciente' : 'Nuevo paciente'" :back="route('patients.index')" />

    <form wire:submit="save" class="card space-y-4 p-5">
        <x-form-error-summary />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="document_type" label="Documento" wire:model.live="document_type" placeholder="">
                @foreach (App\Enums\IdentityDocumentType::cases() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            @if ($document_type !== 'none')
                <x-input name="document_number" label="Número" wire:model.blur="document_number" inputmode="numeric" />
            @endif
        </div>

        <x-input name="first_names" label="Nombres" wire:model="first_names" required />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="paternal_surname" label="Apellido paterno" wire:model="paternal_surname" required />
            <x-input name="maternal_surname" label="Apellido materno" wire:model="maternal_surname" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="preferred_name" label="Apodo" wire:model="preferred_name" maxlength="40" hint="Cómo prefiere que lo llamen (opcional)." />
            <x-input name="occupation" label="Ocupación" wire:model="occupation" maxlength="80" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="address" label="Dirección" wire:model="address" maxlength="255" />
            <x-input name="district" label="Distrito" wire:model="district" maxlength="80" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="birth_date" label="Fecha de nacimiento" type="date" wire:model.live="birth_date" />
            <x-select name="sex" label="Sexo" wire:model="sex">
                @foreach (App\Enums\Sex::cases() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="phone_e164" label="Celular" wire:model.blur="phone_e164" inputmode="tel" hint="9 dígitos, ej. 987 654 321." />
            <x-input name="email" label="Correo" type="email" wire:model.blur="email" />
            <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2">
                <input type="checkbox" wire:model="email_opt_in" class="size-4 accent-accent"> Recibir correos de la clínica (citas, presupuestos, controles)
            </label>
        </div>

        @if ($this->isMinor())
            <x-input name="guardian_name" label="Apoderado" wire:model="guardian_name" required hint="Obligatorio si es menor de 18 años." />
        @endif

        <x-select name="status" label="Estado" wire:model.live="status" placeholder="">
            @foreach (App\Enums\PatientStatus::cases() as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>

        <label class="flex items-start gap-2 text-sm text-ink-2">
            <input type="checkbox" wire:model="data_consent" class="mt-0.5 size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
            <span>El paciente (o su apoderado) autoriza el tratamiento de sus datos personales.</span>
        </label>
        <x-field-error name="data_consent" />

        <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar</button>
    </form>
</div>
