<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Expense;
use App\Models\User;
use App\Services\ExpenseCsvImporter;
use App\Services\ExpenseService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

/*
 * Paridad con el módulo de gastos de la referencia: editar, rubros seguro/mantenimiento,
 * totales del mes por rubro y validación del CSV sin guardar.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function parityExpense(array $overrides = []): array
{
    return array_merge([
        'expense_date' => ClinicClock::today()->toDateString(),
        'category' => ExpenseCategory::Rent->value,
        'description' => 'Alquiler del local',
        'supplier_name' => '',
        'document_number' => '',
        'amount' => '1000.00',
        'method' => PaymentMethod::Transfer->value,
        'notes' => '',
    ], $overrides);
}

function parityCsvPath(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'gastos');
    file_put_contents($path, $content);

    return $path;
}

test('incluye los rubros seguro y mantenimiento', function () {
    $service = app(ExpenseService::class);

    $insurance = $service->register(parityExpense(['category' => 'insurance', 'description' => 'Póliza anual']));
    $repair = $service->register(parityExpense(['category' => 'maintenance', 'description' => 'Reparación de sillón']));

    expect($insurance->category)->toBe(ExpenseCategory::Insurance)
        ->and($repair->category)->toBe(ExpenseCategory::Maintenance)
        ->and(ExpenseCategory::Insurance->label())->toBe('Seguros')
        ->and(ExpenseCategory::Maintenance->label())->toBe('Mantenimiento y reparaciones');
});

test('edita un gasto vigente desde la pantalla', function () {
    $expense = app(ExpenseService::class)->register(parityExpense());

    Volt::test('pages.expenses.index')
        ->call('startEdit', $expense->id)
        ->assertSet('editingId', $expense->id)
        ->assertSet('form.amount', '1000.00')
        ->assertSee('Guardar cambios')
        ->set('form.amount', '1100.50')
        ->set('form.category', ExpenseCategory::Utilities->value)
        ->set('form.description', 'Luz de noviembre')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editingId', null)
        ->assertSee('Gasto actualizado.')
        ->assertSee('Luz de noviembre');

    $expense->refresh();
    expect(Expense::query()->count())->toBe(1)
        ->and((string) $expense->amount)->toBe('1100.50')
        ->and($expense->category)->toBe(ExpenseCategory::Utilities)
        ->and($expense->recorded_by)->toBe($this->admin->id);
});

test('editar aplica las mismas reglas que el alta', function () {
    $expense = app(ExpenseService::class)->register(parityExpense());

    Volt::test('pages.expenses.index')
        ->call('startEdit', $expense->id)
        ->set('form.amount', '0')
        ->set('form.description', '')
        ->call('save')
        ->assertHasErrors(['form.description']);

    expect((string) $expense->fresh()->amount)->toBe('1000.00');
});

test('un gasto anulado no se edita', function () {
    $service = app(ExpenseService::class);
    $expense = $service->register(parityExpense());
    $service->void($expense, 'Duplicado');

    expect(fn () => $service->update($expense->fresh(), parityExpense(['amount' => '5.00'])))
        ->toThrow(ValidationException::class);

    expect(fn () => Volt::test('pages.expenses.index')->call('startEdit', $expense->id))
        ->toThrow(ModelNotFoundException::class);

    expect((string) $expense->fresh()->amount)->toBe('1000.00');
});

test('editar exige permiso de gestión', function () {
    $expense = app(ExpenseService::class)->register(parityExpense());

    $viewer = User::factory()->create(['clinic_id' => $this->admin->clinic_id])->givePermissionTo('expenses.view');
    $this->actingAs($viewer);

    Volt::test('pages.expenses.index')
        ->call('startEdit', $expense->id)
        ->assertForbidden();
});

test('guardar una edición exige permiso de gestión aunque se fuerce el id', function () {
    $expense = app(ExpenseService::class)->register(parityExpense());

    $viewer = User::factory()->create(['clinic_id' => $this->admin->clinic_id])->givePermissionTo('expenses.view');
    $this->actingAs($viewer);

    Volt::test('pages.expenses.index')
        ->set('editingId', $expense->id)
        ->set('form', parityExpense(['amount' => '1.00']))
        ->call('save')
        ->assertForbidden();

    expect((string) $expense->fresh()->amount)->toBe('1000.00');
});

test('editar solo el monto conserva fijo, proveedor, comprobante, método y notas', function () {
    $expense = app(ExpenseService::class)->register(parityExpense([
        'is_recurring' => true,
        'supplier_name' => 'Inmobiliaria Sur',
        'document_number' => 'F001-123',
        'method' => PaymentMethod::Yape->value,
        'notes' => 'Pago adelantado',
    ]));

    Volt::test('pages.expenses.index')
        ->call('startEdit', $expense->id)
        ->set('form.amount', '1050.00')
        ->call('save')
        ->assertHasNoErrors();

    $expense->refresh();
    expect((string) $expense->amount)->toBe('1050.00')
        ->and($expense->is_recurring)->toBeTrue()
        ->and($expense->supplier_name)->toBe('Inmobiliaria Sur')
        ->and($expense->document_number)->toBe('F001-123')
        ->and($expense->method)->toBe(PaymentMethod::Yape)
        ->and($expense->notes)->toBe('Pago adelantado');
});

test('acepta la etiqueta anterior «Equipos y mantenimiento» al importar', function () {
    $day = ClinicClock::today()->toDateString();
    $csv = "fecha,rubro,descripcion,monto\n$day,Equipos y mantenimiento,Autoclave,800\n";

    expect(app(ExpenseCsvImporter::class)->import(parityCsvPath($csv)))->toBe(['created' => 1, 'errors' => []])
        ->and(Expense::query()->sole()->category)->toBe(ExpenseCategory::Equipment);
});

test('totales del mes por rubro: solo vigentes y solo ese mes', function () {
    $service = app(ExpenseService::class);
    $thisMonth = ClinicClock::today()->startOfMonth();
    $lastMonth = $thisMonth->copy()->subMonth();

    $service->register(parityExpense(['expense_date' => $thisMonth->toDateString(), 'amount' => '1000.00']));
    $service->register(parityExpense(['expense_date' => $thisMonth->toDateString(), 'category' => 'utilities', 'description' => 'Agua', 'amount' => '80.25']));
    $voided = $service->register(parityExpense(['expense_date' => $thisMonth->toDateString(), 'category' => 'utilities', 'description' => 'Duplicado', 'amount' => '500.00']));
    $service->void($voided, 'Duplicado');
    $service->register(parityExpense(['expense_date' => $lastMonth->toDateString(), 'amount' => '900.00']));

    $totals = $service->totalsByCategoryForMonth($thisMonth->year, $thisMonth->month);

    expect($totals->keys()->sort()->values()->all())->toBe(['rent', 'utilities'])
        ->and((string) $totals['rent'])->toBe('1000.00')
        ->and((string) $totals['utilities'])->toBe('80.25');

    $previous = $service->totalsByCategoryForMonth($lastMonth->year, $lastMonth->month);
    expect((string) $previous['rent'])->toBe('900.00');

    Volt::test('pages.expenses.index')
        ->assertSet('month', $thisMonth->format('Y-m'))
        ->assertSeeInOrder(['por rubro', 'Alquiler', 'S/ 1,000.00', 'Servicios', 'S/ 80.25'])
        ->set('month', $lastMonth->format('Y-m'))
        ->assertSee('S/ 900.00')
        ->set('category', ExpenseCategory::Utilities->value)
        ->assertSee('S/ 900.00');
});

test('validar el CSV no guarda nada y cuenta filas válidas', function () {
    $today = ClinicClock::today()->format('d/m/Y');
    $csv = "fecha;rubro;descripcion;monto\n$today;alquiler;Local;1200\n$today;otros;Útiles;15,50\n";

    $result = app(ExpenseCsvImporter::class)->preview(parityCsvPath($csv));

    expect($result)->toMatchArray(['total' => 2, 'valid' => 2, 'created' => 0, 'errors' => []])
        ->and(Expense::query()->count())->toBe(0);

    Volt::test('pages.expenses.index')
        ->set('csvFile', UploadedFile::fake()->createWithContent('gastos.csv', $csv))
        ->call('previewImport')
        ->assertHasNoErrors()
        ->assertSet('importPreview', ['total' => 2, 'valid' => 2])
        ->assertSee('no se guardó nada');

    expect(Expense::query()->count())->toBe(0);
});

test('validar el CSV reporta las filas con error sin guardar', function () {
    $today = ClinicClock::today()->format('d/m/Y');
    $csv = "fecha,rubro,descripcion,monto\n$today,otros,Bien,10\n$today,inventado,Mal,20\n";

    $result = app(ExpenseCsvImporter::class)->preview(parityCsvPath($csv));

    expect($result['total'])->toBe(2)
        ->and($result['valid'])->toBe(1)
        ->and(array_keys($result['errors']))->toBe([3])
        ->and(Expense::query()->count())->toBe(0);
});

test('importa CSV con cabeceras en inglés y códigos de rubro de la referencia', function () {
    $day = ClinicClock::today()->subDay()->toDateString();
    $csv = "category,amount,expense_date,description\n"
        ."salaries,2500.00,$day,Planilla asistente\n"
        ."insurance,\"300,00\",$day,Seguro del local\n"
        ."maintenance,120,$day,Compresora\n";

    $result = app(ExpenseCsvImporter::class)->import(parityCsvPath($csv));

    expect($result)->toBe(['created' => 3, 'errors' => []])
        ->and(Expense::query()->where('category', ExpenseCategory::Payroll->value)->value('description'))->toBe('Planilla asistente')
        ->and((string) Expense::query()->where('category', 'insurance')->sole()->amount)->toBe('300.00')
        ->and(Expense::query()->where('category', 'maintenance')->sole()->method)->toBe(PaymentMethod::Other);
});
