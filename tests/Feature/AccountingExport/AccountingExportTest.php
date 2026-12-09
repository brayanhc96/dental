<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\AccountingExportService;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use App\Support\Money;
use Database\Seeders\Permissions\AccountingExportPermissionsSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);
    $this->seed(AccountingExportPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);

    $this->day = ClinicClock::today();
    $this->patient = Patient::factory()->create(['clinic_id' => $this->admin->clinic_id]);

    app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
        'amount' => '150.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'REC-TEST',
        'paid_date' => $this->day->toDateString(),
    ]);

    app(ExpenseService::class)->register([
        'expense_date' => $this->day->toDateString(),
        'category' => ExpenseCategory::Supplies->value,
        'description' => 'Material odontológico',
        'amount' => '80.50',
        'method' => PaymentMethod::Transfer,
        'supplier_name' => 'Proveedor Test',
    ]);
});

test('previsualiza cobros y gastos del periodo', function () {
    Volt::test('pages.accounting-export.index')
        ->set('from', $this->day->toDateString())
        ->set('to', $this->day->toDateString())
        ->call('runPreview')
        ->assertHasNoErrors()
        ->assertSet('preview.payment_count', 1)
        ->assertSet('preview.expense_count', 1)
        ->assertSee('Total cobros vigentes');
});

test('descarga zip con cobros y gastos csv', function () {
    $from = $this->day->toDateString();

    $response = $this->get(route('accounting-export.run', [
        'desde' => $from,
        'hasta' => $from,
        'estado' => ['vigente'],
        'separador' => 'coma',
    ]));

    $response->assertDownload('contador_'.$from.'_'.$from.'.zip');

    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue()
        ->and($zip->getFromName('cobros.csv'))->toContain('numero,fecha_pago,paciente')
        ->and($zip->getFromName('gastos.csv'))->toContain('fecha,rubro,descripcion');
    $zip->close();
});

test('exportar para contador exige permiso de descarga', function () {
    $reader = User::factory()->create()->givePermissionTo('accounting_export.export.read');
    $this->actingAs($reader);

    $this->get(route('accounting-export.run', [
        'desde' => $this->day->toDateString(),
        'hasta' => $this->day->toDateString(),
    ]))->assertForbidden();
});

test('totales de exportación solo suman registros vigentes', function () {
    $rows = [
        ['estado' => 'vigente', 'importe' => Money::of('10.00')],
        ['estado' => 'anulado', 'importe' => Money::of('99.00')],
    ];

    expect((string) AccountingExportService::total($rows))->toBe('10.00');
});
