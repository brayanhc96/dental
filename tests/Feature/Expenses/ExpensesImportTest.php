<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Expense;
use App\Models\User;
use App\Services\ExpenseService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function expensesCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('gastos.csv', $content);
}

test('importa gastos desde CSV con punto y coma, fechas peruanas y etiquetas en español', function () {
    $day = ClinicClock::today()->subDays(2);
    $csv = "\u{FEFF}Fecha;Rubro;Descripción;Monto;Método de pago;Proveedor;Comprobante;Notas;Fijo\n"
        .$day->format('d/m/Y').";Alquiler;Alquiler del local;S/ 1,200.00;Transferencia;Inmobiliaria Prueba;F001-9;;sí\n"
        ."\n"
        .$day->format('Y-m-d').";laboratory;Prótesis pieza 21;350,50;;;;;no\n";

    Volt::test('pages.expenses.index')
        ->set('csvFile', expensesCsv($csv))
        ->call('import')
        ->assertHasNoErrors()
        ->assertSet('importErrors', [])
        ->assertSee('Se importaron 2 gastos.');

    $rent = Expense::query()->where('category', ExpenseCategory::Rent->value)->sole();
    expect((string) $rent->amount)->toBe('1200.00')
        ->and($rent->method)->toBe(PaymentMethod::Transfer)
        ->and($rent->is_recurring)->toBeTrue()
        ->and($rent->expense_date->toDateString())->toBe($day->toDateString())
        ->and($rent->clinic_id)->toBe($this->admin->clinic_id)
        ->and($rent->recorded_by)->toBe($this->admin->id);

    $lab = Expense::query()->where('category', ExpenseCategory::Laboratory->value)->sole();
    expect((string) $lab->amount)->toBe('350.50')
        ->and($lab->method)->toBe(PaymentMethod::Other)
        ->and($lab->is_recurring)->toBeFalse();
});

test('si una fila falla no importa ninguna y dice qué fila corregir', function () {
    $today = ClinicClock::today()->format('d/m/Y');
    $csv = "fecha,rubro,descripcion,monto\n"
        ."$today,otros,Gasto correcto,10.00\n"
        ."$today,inventado,Rubro malo,20.00\n"
        ."$today,otros,,0\n";

    Volt::test('pages.expenses.index')
        ->set('csvFile', expensesCsv($csv))
        ->call('import')
        ->assertSee('No se importó ningún gasto')
        ->assertSee('Fila 3:')
        ->assertSee('Fila 4:')
        ->assertDontSee('Fila 2:');

    expect(Expense::query()->count())->toBe(0);
});

test('rechaza un CSV sin las columnas obligatorias', function () {
    Volt::test('pages.expenses.index')
        ->set('csvFile', expensesCsv("fecha;descripcion\n01/01/2026;Algo\n"))
        ->call('import')
        ->assertSee('Faltan columnas obligatorias');

    expect(Expense::query()->count())->toBe(0);
});

test('importar exige permiso de gestión de gastos', function () {
    $viewer = User::factory()->create()->givePermissionTo('expenses.view');

    $this->actingAs($viewer);

    Volt::test('pages.expenses.index')
        ->set('csvFile', expensesCsv("fecha,rubro,descripcion,monto\n"))
        ->call('import')
        ->assertForbidden();
});

test('marca gastos fijos, filtra por tipo y suma por mes', function () {
    $service = app(ExpenseService::class);
    $today = ClinicClock::today();
    $lastMonth = $today->subMonthNoOverflow()->startOfMonth();

    $service->register([
        'expense_date' => $today->toDateString(), 'category' => ExpenseCategory::Rent->value,
        'description' => 'Alquiler este mes', 'amount' => '1000.00', 'method' => PaymentMethod::Transfer->value,
        'is_recurring' => true,
    ]);
    $service->register([
        'expense_date' => $lastMonth->toDateString(), 'category' => ExpenseCategory::Rent->value,
        'description' => 'Alquiler mes pasado', 'amount' => '900.00', 'method' => PaymentMethod::Transfer->value,
        'is_recurring' => true,
    ]);
    $service->register([
        'expense_date' => $today->toDateString(), 'category' => ExpenseCategory::Supplies->value,
        'description' => 'Guantes', 'amount' => '45.00', 'method' => PaymentMethod::Cash->value,
    ]);

    $totals = $service->monthlyTotals(Expense::query());
    expect($totals->keys()->all())->toBe([$today->format('Y-m'), $lastMonth->format('Y-m')])
        ->and((string) $totals[$today->format('Y-m')])->toBe('1045.00')
        ->and((string) $totals[$lastMonth->format('Y-m')])->toBe('900.00');

    Volt::test('pages.expenses.index')
        ->set('kind', 'fijo')
        ->assertSee('Alquiler este mes')
        ->assertDontSee('Guantes')
        ->assertSee('S/ 1,900.00');

    Volt::test('pages.expenses.index')
        ->set('kind', 'variable')
        ->assertSee('Guantes')
        ->assertDontSee('Alquiler mes pasado');
});

test('el formulario guarda la marca de gasto fijo', function () {
    Volt::test('pages.expenses.index')
        ->set('form.expense_date', ClinicClock::today()->toDateString())
        ->set('form.category', ExpenseCategory::Payroll->value)
        ->set('form.description', 'Sueldo asistente')
        ->set('form.amount', '1500.00')
        ->set('form.is_recurring', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::query()->sole()->is_recurring)->toBeTrue();
});
