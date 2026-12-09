<?php

use App\Enums\MedicationForm;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\MedicationCatalogItem;
use App\Models\User;
use App\Services\MedicationCatalogService;
use Database\Seeders\MedicationCatalogSeeder;
use Database\Seeders\Permissions\PrescriptionsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PrescriptionsPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->catalog = app(MedicationCatalogService::class);
});

test('el set inicial de la referencia tiene 56 medicamentos y es idempotente', function () {
    expect(MedicationCatalogService::STARTER_SET)->toHaveCount(56);

    expect($this->catalog->seedStarterSet())->toBe(['created' => 56, 'skipped' => 0])
        ->and($this->catalog->seedStarterSet())->toBe(['created' => 0, 'skipped' => 56])
        ->and(MedicationCatalogItem::query()->count())->toBe(56);

    $amox = MedicationCatalogItem::query()->where('name', 'Amoxicilina 500 mg')->sole();
    expect($amox->dose)->toBe('500')
        ->and($amox->unit)->toBe('mg')
        ->and($amox->form)->toBe(MedicationForm::Capsule)
        ->and($amox->requires_prescription)->toBeTrue()
        ->and($amox->is_active)->toBeTrue();

    $chx = MedicationCatalogItem::query()->where('name', 'Clorhexidina 0.2%')->sole();
    expect($chx->form)->toBe(MedicationForm::Mouthwash)
        ->and($chx->requires_prescription)->toBeFalse()
        ->and($chx->dose)->toBeNull();

    expect(MedicationCatalogItem::query()->where('requires_prescription', false)->count())->toBe(18);
});

test('el set inicial no se rompe si ya existe un nombre escrito sin tilde', function () {
    $this->catalog->create(['name' => 'Ondansetron', 'form' => 'tablet']);

    expect($this->catalog->seedStarterSet())->toBe(['created' => 55, 'skipped' => 1])
        ->and(MedicationCatalogItem::query()->count())->toBe(56);
});

test('el seeder carga el set en cada clínica sin duplicar', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);

    $this->seed(MedicationCatalogSeeder::class);
    $this->seed(MedicationCatalogSeeder::class);

    expect(MedicationCatalogItem::withoutGlobalScopes()->where('clinic_id', $this->admin->clinic_id)->count())->toBe(56)
        ->and(MedicationCatalogItem::withoutGlobalScopes()->where('clinic_id', $other->id)->count())->toBe(56);
});

test('crear valida forma y longitudes y rechaza nombres repetidos sin distinguir mayúsculas', function () {
    $item = $this->catalog->create(['name' => '  Ketoprofeno 100 mg ', 'dose' => '100', 'unit' => 'mg', 'form' => 'tablet', 'requires_prescription' => true, 'is_active' => true]);

    expect($item->name)->toBe('Ketoprofeno 100 mg')
        ->and($item->clinic_id)->toBe($this->admin->clinic_id);

    expect(fn () => $this->catalog->create(['name' => 'KETOPROFENO 100 MG', 'form' => 'tablet']))
        ->toThrow(ValidationException::class, 'Ya existe un medicamento con este nombre.');
    expect(fn () => $this->catalog->create(['name' => 'X', 'form' => 'powder']))
        ->toThrow(ValidationException::class, 'Elige una forma farmacéutica válida.');
    expect(fn () => $this->catalog->create(['name' => str_repeat('a', 151), 'form' => 'tablet']))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->catalog->create(['name' => '', 'form' => 'tablet']))
        ->toThrow(ValidationException::class, 'Escribe el nombre del medicamento.');
});

test('editar es parcial y renombrar sobre otro existente se rechaza', function () {
    $a = $this->catalog->create(['name' => 'Medicamento A', 'form' => 'tablet']);
    $this->catalog->create(['name' => 'Medicamento B', 'form' => 'tablet']);

    $this->catalog->update($a, ['is_active' => false]);
    expect($a->fresh()->is_active)->toBeFalse()->and($a->fresh()->name)->toBe('Medicamento A');

    $this->catalog->update($a, ['name' => 'medicamento a']);
    expect($a->fresh()->name)->toBe('medicamento a');

    expect(fn () => $this->catalog->update($a, ['name' => 'MEDICAMENTO B']))
        ->toThrow(ValidationException::class, 'Ya existe un medicamento con este nombre.');
});

test('el mismo nombre puede existir en otra clínica', function () {
    $this->catalog->create(['name' => 'Medicamento A', 'form' => 'tablet']);
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($foreign);

    expect(MedicationCatalogItem::query()->count())->toBe(0);
    $this->catalog->create(['name' => 'Medicamento A', 'form' => 'tablet']);
    expect(MedicationCatalogItem::withoutGlobalScopes()->count())->toBe(2);
});

test('lista: búsqueda, filtro por forma y por estado, ordenada por nombre', function () {
    $this->catalog->seedStarterSet();
    $this->catalog->update(MedicationCatalogItem::query()->where('name', 'Aciclovir')->sole(), ['is_active' => false]);

    expect($this->catalog->list('aciclovir')->pluck('name')->all())->toBe(['Aciclovir', 'Aciclovir 5%', 'Valaciclovir'])
        ->and($this->catalog->list('aciclovir', null, true)->pluck('name')->all())->toBe(['Aciclovir 5%', 'Valaciclovir'])
        ->and($this->catalog->list(null, 'varnish')->pluck('name')->all())->toBe(['Fluoruro de sodio barniz 5%'])
        ->and($this->catalog->list(null, null, false)->total())->toBe(1)
        ->and($this->catalog->list()->total())->toBe(56)
        ->and($this->catalog->list()->perPage())->toBe(50);
});

test('borrar un medicamento no toca las recetas (enlace blando)', function () {
    $item = $this->catalog->create(['name' => 'Medicamento A', 'form' => 'tablet']);
    $this->catalog->delete($item);

    expect(MedicationCatalogItem::query()->count())->toBe(0);
});

test('pantalla: el admin carga el set, añade, edita y elimina', function () {
    $component = Volt::test('pages.settings.medications.index')
        ->call('seed')
        ->assertSee('Amoxicilina 500 mg')
        ->call('openCreate')
        ->set('item.name', 'Ketoprofeno 100 mg')
        ->set('item.form', 'tablet')
        ->call('save')
        ->assertHasNoErrors()
        ->call('openCreate')
        ->set('item.name', 'amoxicilina 500 MG')
        ->call('save')
        ->assertHasErrors(['item.name']);

    $keto = MedicationCatalogItem::query()->where('name', 'Ketoprofeno 100 mg')->sole();
    $component->call('cancelForm')
        ->call('startEdit', $keto->id)
        ->set('item.is_active', false)
        ->call('save')
        ->assertHasNoErrors();
    expect($keto->fresh()->is_active)->toBeFalse();

    $component->set('status', 'inactive')
        ->assertViewHas('medications', fn ($p) => $p->total() === 1)
        ->set('status', '')
        ->set('form', 'mouthwash')
        ->assertViewHas('medications', fn ($p) => $p->total() === 5)
        ->call('delete', $keto->id);
    expect(MedicationCatalogItem::query()->count())->toBe(56);
});

test('pantalla: el odontólogo consulta pero no gestiona; configuración enlaza', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    Volt::test('pages.settings.medications.index')
        ->assertViewHas('canManage', false)
        ->assertDontSee('data-testid="nuevo-medicamento"', false)
        ->call('openCreate')->assertForbidden();

    $this->get(route('settings.index'))
        ->assertOk()
        ->assertSee('href="'.route('settings.medications.index').'"', false)
        ->assertSee('href="'.route('settings.prescription-templates.index').'"', false);
});
