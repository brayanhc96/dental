<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientLoginChallenge;
use App\Models\User;
use App\Services\PatientPortal;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Livewire\Volt\Volt;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Clinic::query()->whereKey(1)->update(['portal_enabled' => true]);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->ana = portalPatient('45678901', '1990-05-10', '+51987654321', 'Ana');
    $this->beto = portalPatient('11223344', '1985-02-20', '+51911222333', 'Beto');
});

function portalPatient(string $document, string $birth, string $phone, string $name): Patient
{
    return Patient::factory()->create([
        'first_names' => $name,
        'paternal_surname' => 'Portal',
        'document_type' => 'dni',
        'document_number' => $document,
        'birth_date' => $birth,
        'phone_e164' => $phone,
        'portal_enabled' => true,
    ]);
}

function portalAppointment(Patient $patient, User $dentist, string $startsIn, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
{
    $start = now()->addHours((int) $startsIn);
    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addMinutes(30),
        'status' => $status,
        'source' => AppointmentSource::Staff,
    ]);
    $appointment->save();

    return $appointment;
}

/** Entra al portal por el flujo real (documento, fecha, código) y devuelve el desafío usado. */
function portalSignIn(object $test, Patient $patient): void
{
    Volt::test('pages.portal.login')
        ->set('documentNumber', $patient->document_number)
        ->set('birthDate', $patient->birth_date->format('Y-m-d'))
        ->call('identify')
        ->assertHasNoErrors();

    $challenge = PatientLoginChallenge::query()->where('patient_id', $patient->id)->latest('id')->firstOrFail();
    $code = Crypt::decryptString((string) $challenge->code_cipher);

    Volt::test('pages.portal.login')
        ->set('step', 'verify')
        ->set('code', $code)
        ->call('verify')
        ->assertHasNoErrors();
}

test('el personal del consultorio no entra al portal y el paciente no entra al panel', function () {
    $this->actingAs($this->admin)
        ->get(route('portal.home'))
        ->assertRedirect(route('portal.login'));

    portalSignIn($this, $this->ana);
    $this->withSession(['portal_last_activity' => now()->timestamp])
        ->get(route('dashboard'))
        ->assertStatus(302);
});

test('con el portal desactivado en la clínica no hay acceso', function () {
    Clinic::query()->whereKey(1)->update(['portal_enabled' => false]);

    $this->get(route('portal.login'))->assertStatus(503);
});

test('el inicio de sesión responde igual si el documento o la fecha no coinciden', function () {
    $mensaje = PatientPortal::GENERIC_FAILURE;

    Volt::test('pages.portal.login')
        ->set('documentNumber', '99999999')
        ->set('birthDate', '1990-05-10')
        ->call('identify')
        ->assertHasErrors(['documentNumber'])
        ->assertSee($mensaje);

    Volt::test('pages.portal.login')
        ->set('documentNumber', $this->ana->document_number)
        ->set('birthDate', '1991-01-01')
        ->call('identify')
        ->assertHasErrors(['documentNumber'])
        ->assertSee($mensaje);

    expect(PatientLoginChallenge::query()->count())->toBe(0);
});

test('el código de 6 dígitos da acceso y se guarda solo como hash', function () {
    portalSignIn($this, $this->ana);

    expect(Auth::guard('patient')->check())->toBeTrue()
        ->and(Auth::guard('patient')->id())->toBe($this->ana->id);

    $challenge = PatientLoginChallenge::query()->where('patient_id', $this->ana->id)->firstOrFail();
    expect($challenge->status)->toBe(PatientLoginChallenge::STATUS_VERIFIED)
        ->and($challenge->code_cipher)->toBeNull()
        ->and(strlen($challenge->code_hash))->toBe(64);
});

test('tras cinco códigos incorrectos el desafío queda bloqueado y tres bloqueos cierran la cuenta', function () {
    $portal = app(PatientPortal::class);

    for ($round = 0; $round < 3; $round++) {
        $challenge = $portal->issue($this->ana);
        expect($challenge)->not->toBeNull();

        for ($i = 0; $i < PatientPortal::MAX_ATTEMPTS; $i++) {
            expect($portal->verify($challenge, '000000'))->toBeFalse();
        }
        expect($challenge->refresh()->status)->toBe(PatientLoginChallenge::STATUS_LOCKED);
    }

    $this->ana->refresh();
    expect($this->ana->portal_locked_until)->not->toBeNull()
        ->and($this->ana->portal_locked_until->isFuture())->toBeTrue();

    Volt::test('pages.portal.login')
        ->set('documentNumber', $this->ana->document_number)
        ->set('birthDate', '1990-05-10')
        ->call('identify')
        ->assertHasErrors(['documentNumber'])
        ->assertSee(PatientPortal::GENERIC_FAILURE);
});

test('el paciente ve solo sus citas en el portal', function () {
    $mine = portalAppointment($this->ana, $this->dentist, '72');
    portalAppointment($this->beto, $this->dentist, '72');

    portalSignIn($this, $this->ana);
    $this->withSession(['portal_last_activity' => now()->timestamp])
        ->get(route('portal.home'))
        ->assertOk()
        ->assertSee($mine->starts_at->timezone(config('clinic.timezone'))->format('d/m/Y'))
        ->assertDontSee('Beto');
});

test('no cancela la cita de otro paciente (404) ni citas con menos de 12 horas', function () {
    $theirs = portalAppointment($this->beto, $this->dentist, '72');
    $tooSoon = portalAppointment($this->ana, $this->dentist, '5');
    $later = portalAppointment($this->ana, $this->dentist, '72');
    $portal = app(PatientPortal::class);

    expect(fn () => $portal->cancelAppointment($this->ana, $theirs->id))
        ->toThrow(NotFoundHttpException::class);
    expect($theirs->refresh()->status)->toBe(AppointmentStatus::Scheduled);

    expect($portal->cancelAppointment($this->ana, $tooSoon->id))->toContain('Faltan menos de 12 horas');
    expect($tooSoon->refresh()->status)->toBe(AppointmentStatus::Scheduled);

    expect($portal->cancelAppointment($this->ana, $later->id))->toBeNull();
    expect($later->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    expect(AuditLog::query()->where('action', 'portal.appointment_cancelled')->where('actor_type', 'patient')->exists())->toBeTrue();
});

test('la sesión del portal caduca por inactividad', function () {
    portalSignIn($this, $this->ana);
    $this->withSession(['portal_last_activity' => now()->subMinutes(PatientPortal::IDLE_MINUTES + 5)->timestamp])
        ->get(route('portal.home'))
        ->assertRedirect(route('portal.login'));
});

test('el portal no muestra datos clínicos', function () {
    portalSignIn($this, $this->ana);
    $this->withSession(['portal_last_activity' => now()->timestamp])
        ->get(route('portal.home'))
        ->assertOk()
        ->assertDontSee('Odontograma')
        ->assertDontSee('Diagnóstico')
        ->assertDontSee('Evolución');
});

test('solo quien puede entregar códigos ve la bandeja y el enlace de WhatsApp', function () {
    app(PatientPortal::class)->issue($this->ana);

    $this->actingAs($this->reception)
        ->get(route('portal.deliveries'))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('portal.deliveries'))
        ->assertOk()
        ->assertSee('Enviar por WhatsApp')
        ->assertSee('wa.me/51987654321', false);
});
