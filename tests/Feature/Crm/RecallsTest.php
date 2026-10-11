<?php

use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\ContactLog;
use App\Models\Patient;
use App\Models\User;
use App\Services\RecallSequence;
use App\Support\ClinicClock;
use App\Support\WhatsAppLink;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->today = CarbonImmutable::parse(ClinicClock::today()->toDateString(), ClinicClock::timezone());
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
});

/** Paciente cuya última visita fue hace $daysAgo días + 6 meses (vencimiento = hoy - $overdue). */
function recallPatient(object $test, int $overdue = 0, array $attributes = []): Patient
{
    // Vencimiento = hoy - $overdue; la última visita es ese vencimiento - 6 meses (ida y vuelta exacta).
    $lastVisit = $test->today->subDays($overdue)->subMonthsNoOverflow(6);

    return Patient::factory()->create(array_merge([
        'last_visit_on' => $lastVisit->toDateString(),
        'phone_e164' => '+51987654321',
    ], $attributes));
}

test('la secuencia avisa en el vencimiento, a los 20 días y a los 65 días', function () {
    $patient = recallPatient($this, 0);
    $sequence = app(RecallSequence::class);

    expect($sequence->evaluate($patient, 6, $this->today))
        ->toMatchArray(['notice' => 1, 'status' => 'due', 'days_overdue' => 0]);

    ContactLog::query()->create([
        'patient_id' => $patient->id, 'channel' => 'whatsapp',
        'template_key' => 'recall_notice_1', 'contacted_at' => now(),
    ]);
    expect($sequence->evaluate($patient, 6, $this->today))->toMatchArray(['notice' => 2, 'status' => 'waiting']);

    $overdue20 = recallPatient($this, 20);
    ContactLog::query()->create([
        'patient_id' => $overdue20->id, 'channel' => 'whatsapp',
        'template_key' => 'recall_notice_1', 'contacted_at' => now(),
    ]);
    expect($sequence->evaluate($overdue20, 6, $this->today))->toMatchArray(['notice' => 2, 'status' => 'due']);

    $fresh = recallPatient($this, 10);
    expect($sequence->evaluate($fresh, 6, $this->today))->toMatchArray(['notice' => 1, 'status' => 'due']);
    ContactLog::query()->create([
        'patient_id' => $fresh->id, 'channel' => 'whatsapp',
        'template_key' => 'recall_notice_1', 'contacted_at' => now(),
    ]);
    expect($sequence->evaluate($fresh, 6, $this->today))->toMatchArray(['status' => 'waiting']);
});

test('tras el tercer aviso el paciente pasa a reactivar', function () {
    $patient = recallPatient($this, 65);

    foreach ([1, 2, 3] as $n) {
        ContactLog::query()->create([
            'patient_id' => $patient->id, 'channel' => 'whatsapp',
            'template_key' => 'recall_notice_'.$n, 'contacted_at' => now(),
        ]);
    }

    expect(app(RecallSequence::class)->evaluate($patient, 6, $this->today))
        ->toMatchArray(['status' => 'exhausted', 'notices_sent' => 3]);
});

test('sin última visita no hay recall', function () {
    $patient = Patient::factory()->create(['last_visit_on' => null]);

    expect(app(RecallSequence::class)->evaluate($patient, 6, $this->today))->toBeNull();
});

test('el enlace de WhatsApp usa prefijo 51 y codifica el texto', function () {
    expect(WhatsAppLink::url('+51 987 654 321', 'Hola ñ'))
        ->toBe('https://wa.me/51987654321?text=Hola%20%C3%B1')
        ->and(WhatsAppLink::url('987654321', 'x'))->toStartWith('https://wa.me/51987654321')
        ->and(WhatsAppLink::url(null, 'x'))->toBeNull()
        ->and(WhatsAppLink::url('123', 'x'))->toBeNull();
});

test('recepción ve la lista por contactar y puede registrar el contacto', function () {
    $patient = recallPatient($this, 0, ['first_names' => 'Rosa', 'paternal_surname' => 'Vildoso']);

    $this->actingAs($this->reception)
        ->get(route('recalls.index'))
        ->assertOk()
        ->assertSee('Vildoso')
        ->assertSee('wa.me/51987654321', false);

    Volt::test('pages.recalls.index')
        ->call('logContact', $patient->id, 'recall_notice_1')
        ->assertHasNoErrors();

    expect(ContactLog::query()->where('patient_id', $patient->id)->where('template_key', 'recall_notice_1')->count())->toBe(1);
});

test('el odontólogo no accede a seguimiento', function () {
    $this->actingAs($this->dentist)->get(route('recalls.index'))->assertForbidden();
});

test('seguimiento no muestra pacientes de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    Patient::factory()->create([
        'clinic_id' => $other->id,
        'paternal_surname' => 'Ajenoseguimiento',
        'last_visit_on' => $this->today->subMonthsNoOverflow(6)->subDays(5)->toDateString(),
    ]);

    $this->actingAs($this->reception)
        ->get(route('recalls.index'))
        ->assertOk()
        ->assertDontSee('Ajenoseguimiento');
});
