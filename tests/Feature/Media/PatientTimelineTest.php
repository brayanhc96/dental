<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\User;
use App\Services\PatientTimelineService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $this->patient->id,
        'dentist_id' => $this->dentist->id,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->subDay()->addMinutes(30),
        'status' => AppointmentStatus::Completed,
        'completed_at' => now()->subDay(),
        'source' => AppointmentSource::Staff,
    ]);
    $appointment->save();

    $file = (new PatientFile)->forceFill([
        'clinic_id' => 1,
        'patient_id' => $this->patient->id,
        'category' => 'radiograph_periapical',
        'disk' => 'local',
        'path' => 'patients/'.$this->patient->id.'/files/secreto.jpg',
        'original_name' => 'nombre-interno-secreto.jpg',
        'mime' => 'image/jpeg',
        'size_bytes' => 10,
        'uploaded_by' => $this->dentist->id,
    ]);
    $file->save();
});

test('la línea de tiempo lista citas y archivos en orden cronológico descendente', function () {
    $events = app(PatientTimelineService::class)->for($this->patient, $this->dentist);

    $types = array_column($events, 'type');
    expect($types)->toContain('appointment')->toContain('file');

    $times = array_map(fn (array $e) => $e['at']->getTimestamp(), $events);
    $sorted = $times;
    rsort($sorted);
    expect($times)->toBe($sorted);
});

test('la línea de tiempo no expone el nombre original del archivo', function () {
    $this->actingAs($this->dentist);

    Volt::test('pages.patients.show', ['patient' => $this->patient])
        ->call('selectTab', 'timeline')
        ->assertSee('Línea de tiempo')
        ->assertSee('Archivo subido')
        ->assertDontSee('nombre-interno-secreto.jpg');
});

test('la asistente ve citas pero no archivos clínicos en la línea de tiempo', function () {
    $events = app(PatientTimelineService::class)->for($this->patient, $this->assistant);

    $types = array_column($events, 'type');
    expect($types)->toContain('appointment')->not->toContain('file');
});

test('la línea de tiempo no mezcla eventos de otro paciente', function () {
    $other = Patient::factory()->create();

    $events = app(PatientTimelineService::class)->for($other, $this->dentist);

    expect($events)->toBe([]);
});
