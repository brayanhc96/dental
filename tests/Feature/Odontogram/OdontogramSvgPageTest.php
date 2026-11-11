<?php

use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramService;
use App\Support\Fdi;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
});

test('tocar una cara y elegir caries la pinta en rojo con su sigla', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFace', 16, 'o')
        ->assertSet('tooth', 16)
        ->assertSet('surfaces', ['O'])
        ->assertSet('group', 'surface')
        ->call('pickFinding', 'lesion_caries')
        ->assertSet('findingCode', 'lesion_caries')
        ->set('abbreviation', 'CE')
        ->call('applyMarking')
        ->assertHasNoErrors()
        ->assertSet('findingCode', null)
        ->assertSee('data-state="bad"', false)
        ->assertSee('CE');

    expect($patient->activeOdontogram()?->findings()->first()?->surfaces)->toBe(['O']);
});

test('un hallazgo de pieza completa se guarda al elegirlo', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 11)
        ->call('pickFinding', 'fractura')
        ->assertHasNoErrors()
        ->assertSet('findingCode', null)
        ->assertSet('tooth', 11);

    expect($patient->activeOdontogram()?->findings()->count())->toBe(1);
});

test('el diastema pide la segunda pieza y se guarda al elegirla', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 11)
        ->call('pickFinding', 'diastema')
        ->assertSet('findingCode', 'diastema')
        ->assertSet('toothTo', null);

    expect($patient->activeOdontogram()?->findings()->count())->toBe(0);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('pickTooth', 11)
        ->call('pickFinding', 'diastema')
        ->call('pickTooth', 12)
        ->call('confirmMultiMarking')
        ->assertHasNoErrors()
        ->assertSet('findingCode', null);

    $finding = $patient->activeOdontogram()?->findings()->first();

    expect($finding?->origin->value)->toBe('between')
        ->and($finding?->tooth_to)->toBe(12);
});

test('una arcada se elige con un clic y el hallazgo se guarda', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFinding', 'edentulo_total')
        ->assertSet('findingCode', 'edentulo_total')
        ->call('pickArch', 'lower')
        ->assertHasNoErrors()
        ->assertSet('findingCode', null);

    $finding = $patient->activeOdontogram()?->findings()->first();

    expect($finding?->origin->value)->toBe('arch')
        ->and($finding?->arch)->toBe('lower');
});

test('tocar otra vez la pieza seleccionada cierra el registro', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 16)
        ->assertSet('tooth', 16)
        ->call('pickTooth', 16)
        ->assertSet('tooth', null);
});

test('cada pieza se dibuja como svg con caras accesibles', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('viewBox="0 0 40 72"', false)
        ->assertSee('data-testid="pieza-16"', false)
        ->assertSee('Pieza 16, sin hallazgos')
        ->assertSee('data-face="O"', false);
});

test('la dentición mixta muestra cuatro arcadas con piezas temporales', function () {
    $patient = Patient::factory()->create(['birth_date' => '2018-01-01']);

    app(OdontogramService::class)->openInitial($patient, Dentition::Mixed);

    $lowerPermanent = Fdi::sections(Dentition::Mixed)[3]['label'];

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee($lowerPermanent)
        ->assertSee('data-testid="pieza-55"', false)
        ->assertSee('data-testid="pieza-36"', false);
});

test('el selector ignora las vistas que el odontograma no admite', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('setView', 'child')
        ->assertSet('view', null)
        ->assertSee('data-testid="pieza-16"', false)
        ->assertDontSee('data-testid="pieza-55"', false);
});

test('la vista permanente de un odontograma mixto oculta las piezas temporales', function () {
    $patient = Patient::factory()->create(['birth_date' => '2018-01-01']);

    app(OdontogramService::class)->openInitial($patient, Dentition::Mixed);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('setView', 'adult')
        ->assertSet('view', 'adult')
        ->assertSee('Arcada superior')
        ->assertDontSee(Fdi::sections(Dentition::Mixed)[1]['label'])
        ->assertDontSee('data-testid="pieza-55"', false)
        ->assertSee('data-testid="pieza-16"', false);
});

test('la leyenda explica colores y símbolos bajo el gráfico', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('aria-label="Leyenda del odontograma"', false)
        ->assertSee('Azul: bueno o realizado')
        ->assertSee('Rojo: malo o pendiente')
        ->assertSee('Prótesis fija (puente)');
});
