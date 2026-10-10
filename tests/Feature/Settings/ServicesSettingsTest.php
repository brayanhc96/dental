?<?php

use App\Enums\ChargeMode;
use App\Enums\IgvAffectation;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\PriceList;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->category = ServiceCategory::query()->create([
        'clinic_id' => 1, 'name' => 'Operatoria', 'sort_order' => 1,
    ]);
    PriceList::query()->create(['clinic_id' => 1, 'name' => 'Normal', 'is_default' => true, 'is_active' => true]);
});

function serviceInClinic(int $clinicId, int $categoryId, string $code, ?string $price = null): Service
{
    $service = Service::query()->create([
        'clinic_id' => $clinicId,
        'category_id' => $categoryId,
        'code' => $code,
        'name' => "Servicio $code",
        'charge_mode' => ChargeMode::PerTooth,
        'default_duration_min' => 45,
        'igv_affectation' => IgvAffectation::Gravado,
        'is_active' => true,
    ]);

    if ($price !== null) {
        ServicePrice::query()->create([
            'clinic_id' => $clinicId,
            'service_id' => $service->id,
            'price_list_id' => PriceList::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->value('id'),
            'price' => $price,
        ]);
    }

    return $service;
}

test('el administrador ve el catálogo y crea un servicio con precio Normal', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $this->get(route('settings.services.index'))
        ->assertOk()
        ->assertSee('Operatoria');

    Volt::test('pages.settings.services.index')
        ->set('code', 'ope-rc')
        ->set('name', 'Resina compuesta')
        ->set('category_id', $this->category->id)
        ->set('charge_mode', ChargeMode::PerTooth->value)
        ->set('default_duration_min', 60)
        ->set('igv_affectation', IgvAffectation::Gravado->value)
        ->set('price', '160.00')
        ->call('save')
        ->assertHasNoErrors();

    $service = Service::query()->where('code', 'OPE-RC')->first();

    expect($service)->not->toBeNull()
        ->and($service->clinic_id)->toBe(1)
        ->and($service->is_active)->toBeTrue()
        ->and((string) ServicePrice::query()->where('service_id', $service->id)->value('price'))->toBe('160.00');
});

test('editar cambia datos y precio sin reactivar un servicio desactivado', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $service = serviceInClinic(1, $this->category->id, 'OPE-RS', '120.00');
    $service->update(['is_active' => false]);

    Volt::test('pages.settings.services.index')
        ->call('edit', $service->id)
        ->set('name', 'Resina simple actualizada')
        ->set('price', '130.00')
        ->call('save')
        ->assertHasNoErrors();

    $service->refresh();

    expect($service->name)->toBe('Resina simple actualizada')
        ->and($service->is_active)->toBeFalse()
        ->and((string) ServicePrice::query()->where('service_id', $service->id)->value('price'))->toBe('130.00');
});

test('un código repetido en la clínica se rechaza', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    serviceInClinic(1, $this->category->id, 'DX-EVA');

    Volt::test('pages.settings.services.index')
        ->set('code', 'DX-EVA')
        ->set('name', 'Otro nombre')
        ->set('category_id', $this->category->id)
        ->set('charge_mode', ChargeMode::PerService->value)
        ->set('default_duration_min', 30)
        ->set('igv_affectation', IgvAffectation::Gravado->value)
        ->call('save')
        ->assertHasErrors(['code']);
});

test('recepción y asistente no pueden abrir ni usar el catálogo', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);
    $this->actingAs($user);

    $this->get(route('settings.services.index'))->assertForbidden();
})->with([UserRole::Receptionist, UserRole::Assistant]);

test('un servicio de otra clínica no se puede editar ni desactivar', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $otherClinic = Clinic::query()->create(['trade_name' => 'Remota']);
    $otherCategory = ServiceCategory::query()->withoutGlobalScopes()->create([
        'clinic_id' => $otherClinic->id, 'name' => 'Ajena', 'sort_order' => 1,
    ]);
    $foreign = serviceInClinic($otherClinic->id, $otherCategory->id, 'AJE-01');

    expect(fn () => Volt::test('pages.settings.services.index')->call('edit', $foreign->id))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => Volt::test('pages.settings.services.index')->call('toggle', $foreign->id))
        ->toThrow(ModelNotFoundException::class);

    expect($foreign->refresh()->is_active)->toBeTrue();
});

test('agregar categoría crea una categoría de la clínica', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.services.index')
        ->set('newCategory', 'Periodoncia')
        ->call('addCategory')
        ->assertHasNoErrors();

    expect(ServiceCategory::query()->where('name', 'Periodoncia')->where('clinic_id', 1)->exists())->toBeTrue();
});

test('guardar un servicio deja registro en auditoría', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.services.index')
        ->set('code', 'AUD-01')
        ->set('name', 'Servicio auditado')
        ->set('category_id', $this->category->id)
        ->set('charge_mode', ChargeMode::PerService->value)
        ->set('default_duration_min', 30)
        ->set('igv_affectation', IgvAffectation::Gravado->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(AuditLog::query()->whereIn('action', ['settings.services.created', 'settings.services.updated'])->where('clinic_id', 1)->exists())->toBeTrue();
});
