<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Expense;
use App\Models\Patient;
use App\Models\Payment;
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
use Illuminate\Support\Str;

/*
 * Reglas de accounting_export (2026-12-04, sesión Claude): filtro de estado, rango de fechas,
 * aislamiento por clínica, formato «;» con coma decimal + BOM, protección contra fórmulas y permisos.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);
    $this->seed(AccountingExportPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);

    $this->day = ClinicClock::today()->toDateString();
    $this->patient = Patient::factory()->create(['clinic_id' => $this->admin->clinic_id]);
    $this->export = app(AccountingExportService::class);
});

function rulesRegisterPayment(int $patientId, string $amount, string $day): Payment
{
    return app(PaymentService::class)->register([
        'patient_id' => $patientId,
        'amount' => $amount,
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-'.Str::random(8),
        'paid_date' => $day,
    ]);
}

function rulesRegisterExpense(string $amount, string $day, string $description = 'Guantes'): Expense
{
    return app(ExpenseService::class)->register([
        'expense_date' => $day,
        'category' => ExpenseCategory::Supplies->value,
        'description' => $description,
        'amount' => $amount,
        'method' => PaymentMethod::Cash,
    ]);
}

test('el filtro de estado separa vigentes y anulados en cobros y gastos', function () {
    rulesRegisterPayment($this->patient->id, '100.00', $this->day);
    $voided = rulesRegisterPayment($this->patient->id, '40.00', $this->day);
    app(PaymentService::class)->void($voided, 'Error de digitación');

    rulesRegisterExpense('30.00', $this->day);
    $voidedExpense = rulesRegisterExpense('12.00', $this->day);
    app(ExpenseService::class)->void($voidedExpense, 'Duplicado');

    $all = $this->export->preview($this->day, $this->day, AccountingExportService::statuses(null));
    expect($all['payment_count'])->toBe(2)
        ->and($all['expense_count'])->toBe(2)
        ->and((string) $all['total_payments'])->toBe('100.00')
        ->and((string) $all['total_expenses'])->toBe('30.00');

    $onlyVoided = $this->export->preview($this->day, $this->day, AccountingExportService::statuses(['anulado']));
    expect($onlyVoided['payment_count'])->toBe(1)
        ->and($onlyVoided['sample_payments'][0]['estado'])->toBe('anulado')
        ->and($onlyVoided['expense_count'])->toBe(1)
        ->and((string) $onlyVoided['total_payments'])->toBe('0.00');

    $onlyValid = $this->export->preview($this->day, $this->day, AccountingExportService::statuses(['vigente']));
    expect($onlyValid['payment_count'])->toBe(1)
        ->and($onlyValid['expense_count'])->toBe(1);
});

test('estados desconocidos se ignoran y vacío equivale a todos', function () {
    expect(AccountingExportService::statuses(['borrador', 'vigente']))->toBe(['vigente'])
        ->and(AccountingExportService::statuses([]))->toBe(['vigente', 'anulado'])
        ->and(AccountingExportService::statuses(['borrador']))->toBe(['vigente', 'anulado']);
});

test('el rango de fechas deja fuera lo de otros días', function () {
    rulesRegisterPayment($this->patient->id, '50.00', $this->day);
    rulesRegisterExpense('20.00', $this->day);

    $yesterday = ClinicClock::today()->subDay()->toDateString();
    $preview = $this->export->preview($yesterday, $yesterday, AccountingExportService::statuses(null));

    expect($preview['payment_count'])->toBe(0)
        ->and($preview['expense_count'])->toBe(0);
});

test('no exporta cobros ni gastos de otra clínica', function () {
    rulesRegisterPayment($this->patient->id, '70.00', $this->day);

    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $otherAdmin = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($otherAdmin);
    $otherPatient = Patient::factory()->create(['clinic_id' => $other->id]);
    rulesRegisterPayment($otherPatient->id, '999.00', $this->day);
    rulesRegisterExpense('555.00', $this->day, 'Gasto ajeno');

    $this->actingAs($this->admin);
    $preview = $this->export->preview($this->day, $this->day, AccountingExportService::statuses(null));

    expect($preview['payment_count'])->toBe(1)
        ->and((string) $preview['total_payments'])->toBe('70.00')
        ->and($preview['expense_count'])->toBe(0);
});

test('con punto y coma usa coma decimal, BOM y protege textos que parecen fórmulas', function () {
    $csv = AccountingExportService::toCsv(
        [['descripcion' => '=HYPERLINK("http://x")', 'proveedor' => '-Proveedor', 'importe' => Money::of('80.50')]],
        ['descripcion', 'proveedor', 'importe'],
        ';',
    );

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain("descripcion;proveedor;importe\n")
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain("'-Proveedor")
        ->and($csv)->toContain(';80,50');

    $comma = AccountingExportService::toCsv([['importe' => Money::of('80.50')]], ['importe'], ',');
    expect($comma)->toContain("\n80.50");
});

test('el zip con punto y coma trae los importes con coma decimal', function () {
    rulesRegisterPayment($this->patient->id, '150.25', $this->day);

    $response = $this->get(route('accounting-export.run', [
        'desde' => $this->day,
        'hasta' => $this->day,
        'separador' => 'puntoycoma',
    ]));

    $response->assertOk();
    $zip = new ZipArchive;
    expect($zip->open($response->baseResponse->getFile()->getPathname()))->toBeTrue();
    $cobros = (string) $zip->getFromName('cobros.csv');
    $zip->close();

    expect($cobros)->toContain('numero;fecha_pago;paciente')
        ->and($cobros)->toContain('150,25');
});

test('rechaza fechas con formato inválido o separador desconocido', function () {
    $this->get(route('accounting-export.run', ['desde' => '01/12/2026']))->assertSessionHasErrors('desde');
    $this->get(route('accounting-export.run', ['separador' => 'tab']))->assertSessionHasErrors('separador');
});

test('solo el administrador entra a exportar para el contador', function (UserRole $role) {
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('accounting-export.index'))->assertForbidden();
    $this->get(route('accounting-export.run'))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant]);
