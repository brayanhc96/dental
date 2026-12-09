<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Expense;
use App\Models\User;
use App\Services\ExpenseService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function expenseData(array $overrides = []): array
{
    return array_merge([
        'expense_date' => ClinicClock::today()->toDateString(),
        'category' => ExpenseCategory::Laboratory->value,
        'description' => 'Corona de zirconio pieza 16',
        'supplier_name' => 'Laboratorio Prueba',
        'document_number' => 'F001-123',
        'amount' => '350.00',
        'method' => PaymentMethod::Transfer->value,
        'notes' => '',
    ], $overrides);
}

test('el administrador registra un gasto desde la pantalla', function () {
    Volt::test('pages.expenses.index')
        ->set('form', expenseData())
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Corona de zirconio pieza 16')
        ->assertSee('S/ 350.00');

    $expense = Expense::query()->sole();
    expect($expense->category)->toBe(ExpenseCategory::Laboratory)
        ->and((string) $expense->amount)->toBe('350.00')
        ->and($expense->recorded_by)->toBe($this->admin->id)
        ->and($expense->clinic_id)->toBe($this->admin->clinic_id);
});

test('valida monto, rubro, descripción y fecha futura', function () {
    Volt::test('pages.expenses.index')
        ->set('form', expenseData(['amount' => '0', 'category' => 'inventado', 'description' => '']))
        ->call('save')
        ->assertHasErrors(['form.category', 'form.description']);

    expect(fn () => app(ExpenseService::class)->register(expenseData(['amount' => '0.00'])))
        ->toThrow(ValidationException::class);
    expect(fn () => app(ExpenseService::class)->register(expenseData(['expense_date' => ClinicClock::today()->addDays(3)->toDateString()])))
        ->toThrow(ValidationException::class);
    expect(Expense::query()->count())->toBe(0);
});

test('filtra por rubro y suma solo los gastos vigentes', function () {
    $service = app(ExpenseService::class);
    $service->register(expenseData(['amount' => '100.00']));
    $rent = $service->register(expenseData(['category' => ExpenseCategory::Rent->value, 'description' => 'Alquiler local', 'amount' => '1200.00']));
    $voided = $service->register(expenseData(['description' => 'Gasto duplicado', 'amount' => '50.00']));
    $service->void($voided, 'Registrado dos veces');

    Volt::test('pages.expenses.index')
        ->assertSee('S/ 1,300.00')
        ->assertSee('Anulado');

    Volt::test('pages.expenses.index')
        ->set('category', ExpenseCategory::Rent->value)
        ->assertSee('Alquiler local')
        ->assertDontSee('Gasto duplicado')
        ->assertSee('S/ 1,200.00');

    expect($rent->fresh()->isVoided())->toBeFalse()
        ->and($voided->fresh()->void_reason)->toBe('Registrado dos veces');
});

test('anular exige motivo y no borra el gasto', function () {
    $expense = app(ExpenseService::class)->register(expenseData());

    Volt::test('pages.expenses.index')
        ->call('startVoid', $expense->id)
        ->set('voidReason', '')
        ->call('confirmVoid')
        ->assertHasErrors(['voidReason']);

    Volt::test('pages.expenses.index')
        ->call('startVoid', $expense->id)
        ->set('voidReason', 'Error de digitación')
        ->call('confirmVoid')
        ->assertHasNoErrors();

    expect(Expense::query()->count())->toBe(1)
        ->and($expense->fresh()->isVoided())->toBeTrue();
});

test('los otros roles no ven gastos', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);

    $this->actingAs($user)->get(route('expenses.index'))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant]);

test('no muestra gastos de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);

    (new Expense)->forceFill([
        'clinic_id' => $other->id,
        'expense_date' => ClinicClock::today()->toDateString(),
        'category' => ExpenseCategory::Other->value,
        'description' => 'Gasto de otra sede',
        'amount' => '999.00',
        'method' => PaymentMethod::Cash->value,
    ])->save();

    $this->get(route('expenses.index'))
        ->assertOk()
        ->assertDontSee('Gasto de otra sede')
        ->assertSee('No hay gastos con estos filtros');
});
