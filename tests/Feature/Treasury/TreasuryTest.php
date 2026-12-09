<?php

use App\Enums\TreasuryAccountKind;
use App\Enums\TreasuryEntryKind;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Clinic;
use App\Models\TreasuryAccount;
use App\Models\TreasuryEntry;
use App\Models\User;
use App\Services\TreasuryService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\TreasuryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TreasuryPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->treasury = app(TreasuryService::class);
});

function treasuryAccount(string $name, string $opening = '0', TreasuryAccountKind $kind = TreasuryAccountKind::Cash): TreasuryAccount
{
    return app(TreasuryService::class)->createAccount(['name' => $name, 'kind' => $kind->value, 'opening_balance' => $opening]);
}

test('crea una cuenta con saldo inicial y la muestra con su saldo', function () {
    Volt::test('pages.treasury.index')
        ->call('openPanel', 'account')
        ->set('account', ['name' => 'Caja chica', 'kind' => 'cash', 'opening_balance' => '1.250,50'])
        ->call('createAccount')
        ->assertHasNoErrors()
        ->assertSee('Caja chica')
        ->assertSee('S/ 1,250.50')
        ->assertSee('Aún no hay movimientos.');

    $account = TreasuryAccount::query()->sole();
    expect($account->kind)->toBe(TreasuryAccountKind::Cash)
        ->and((string) $account->opening_balance)->toBe('1250.50')
        ->and($account->is_active)->toBeTrue()
        ->and($account->clinic_id)->toBe($this->admin->clinic_id);
});

test('el nombre de la cuenta es único por clínica y se valida', function () {
    treasuryAccount('BCP Soles');

    Volt::test('pages.treasury.index')
        ->set('account', ['name' => 'BCP Soles', 'kind' => 'bank', 'opening_balance' => ''])
        ->call('createAccount')
        ->assertHasErrors(['account.name']);

    Volt::test('pages.treasury.index')
        ->set('account', ['name' => '', 'kind' => 'otro', 'opening_balance' => '-5'])
        ->call('createAccount')
        ->assertHasErrors(['account.name', 'account.kind', 'account.opening_balance']);

    expect(TreasuryAccount::query()->count())->toBe(1);
});

test('la transferencia crea dos patas con el mismo grupo y mueve los saldos', function () {
    $cash = treasuryAccount('Caja', '500');
    $bank = treasuryAccount('Banco', '0', TreasuryAccountKind::Bank);

    Volt::test('pages.treasury.index')
        ->set('transfer', ['from_account_id' => (string) $cash->id, 'to_account_id' => (string) $bank->id, 'amount' => '200.00', 'memo' => 'Depósito del día', 'at' => ''])
        ->call('doTransfer')
        ->assertHasNoErrors();

    $legs = TreasuryEntry::query()->orderBy('id')->get();
    expect($legs)->toHaveCount(2)
        ->and($legs[0]->kind)->toBe(TreasuryEntryKind::TransferOut)
        ->and($legs[0]->account_id)->toBe($cash->id)
        ->and($legs[1]->kind)->toBe(TreasuryEntryKind::TransferIn)
        ->and($legs[1]->account_id)->toBe($bank->id)
        ->and($legs[0]->group_id)->toBe($legs[1]->group_id)
        ->and($legs[0]->created_by)->toBe($this->admin->id)
        ->and((string) $legs[1]->amount)->toBe('200.00');

    $balances = $this->treasury->balances();
    expect((string) $balances[$cash->id])->toBe('300.00')
        ->and((string) $balances[$bank->id])->toBe('200.00');

    expect(AuditLog::query()->where('action', 'treasury.transferred')->count())->toBe(1);
});

test('la transferencia rechaza misma cuenta, cuenta inactiva, monto inválido y fecha futura', function () {
    $cash = treasuryAccount('Caja', '100');
    $bank = treasuryAccount('Banco');

    expect(fn () => $this->treasury->transfer($cash, $cash, '10'))->toThrow(DomainRuleException::class, 'deben ser distintas');
    expect(fn () => $this->treasury->transfer($cash, $bank, '0'))->toThrow(DomainRuleException::class, 'mayor que cero');
    expect(fn () => $this->treasury->transfer($cash, $bank, 'abc'))->toThrow(DomainRuleException::class, 'monto válido');
    expect(fn () => $this->treasury->transfer($cash, $bank, '1,234.50'))->toThrow(DomainRuleException::class, 'monto válido');
    expect(fn () => $this->treasury->transfer($cash, $bank, '10', null, ClinicClock::now()->addHour()->format('Y-m-d\TH:i')))
        ->toThrow(DomainRuleException::class, 'futuro');

    $this->treasury->updateAccount($bank, ['is_active' => false]);
    expect(fn () => $this->treasury->transfer($cash, $bank->fresh(), '10'))->toThrow(DomainRuleException::class, 'desactivada');

    expect(TreasuryEntry::query()->count())->toBe(0);
});

test('acepta una fecha pasada escrita en hora de Lima y la guarda en UTC', function () {
    $cash = treasuryAccount('Caja', '100');
    $bank = treasuryAccount('Banco');

    [$out] = $this->treasury->transfer($cash, $bank, '10', null, '2026-01-15T09:30');

    expect($out->fresh()->at->utc()->format('Y-m-d H:i'))->toBe('2026-01-15 14:30');
});

test('la corrección exige concepto y suma o resta según la dirección', function () {
    $cash = treasuryAccount('Caja', '100');

    $component = Volt::test('pages.treasury.index')
        ->set('selectedId', $cash->id)
        ->call('openPanel', 'correct')
        ->set('correction', ['direction' => 'out', 'amount' => '30', 'memo' => '', 'at' => ''])
        ->call('doCorrect')
        ->assertHasErrors(['correction.memo']);

    $component
        ->set('correction', ['direction' => 'out', 'amount' => '30', 'memo' => 'Faltante en arqueo', 'at' => ''])
        ->call('doCorrect')
        ->assertHasNoErrors()
        ->assertSee('Corrección de salida')
        ->assertSee('Faltante en arqueo')
        ->assertSee('S/ 70.00');

    $this->treasury->correct($cash->fresh(), '5.50', 'in', 'Sobrante');

    expect((string) $this->treasury->balance($cash))->toBe('75.50')
        ->and(AuditLog::query()->where('action', 'treasury.corrected')->count())->toBe(2);
});

test('permite saldo negativo sin bloquear y lo marca en rojo', function () {
    $cash = treasuryAccount('Caja');

    $this->treasury->correct($cash, '40', 'out', 'Pago adelantado');

    expect((string) $this->treasury->balance($cash))->toBe('-40.00');

    Volt::test('pages.treasury.index')
        ->assertSee('-S/ 40.00')
        ->assertSeeHtml('text-danger');
});

test('el extracto va del más reciente al más antiguo', function () {
    $cash = treasuryAccount('Caja', '100');

    $this->treasury->correct($cash, '1', 'in', 'Primero', '2026-01-10T08:00');
    $this->treasury->correct($cash, '2', 'in', 'Tercero', '2026-03-10T08:00');
    $this->treasury->correct($cash, '3', 'in', 'Segundo', '2026-02-10T08:00');

    expect($this->treasury->statement($cash)->pluck('memo')->all())->toBe(['Tercero', 'Segundo', 'Primero']);
});

test('desactivar y reactivar; una cuenta con movimientos no se elimina', function () {
    $cash = treasuryAccount('Caja', '100');
    $empty = treasuryAccount('Vacía');
    $this->treasury->correct($cash, '1', 'in', 'Ajuste');

    Volt::test('pages.treasury.index')
        ->set('selectedId', $cash->id)
        ->call('toggleActive')
        ->assertSee('Cuenta desactivada.')
        ->assertSee('Reactivar');
    expect($cash->fresh()->is_active)->toBeFalse();

    expect(fn () => $this->treasury->deleteAccount($cash))->toThrow(DomainRuleException::class, 'desactívala');

    Volt::test('pages.treasury.index')
        ->set('selectedId', $empty->id)
        ->call('deleteAccount')
        ->assertHasNoErrors();

    expect(TreasuryAccount::query()->pluck('name')->all())->toBe(['Caja']);
});

test('solo el administrador entra a tesorería', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);

    $this->actingAs($user)->get(route('treasury.index'))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant]);

test('el administrador ve la pantalla y el menú', function () {
    $this->get(route('treasury.index'))
        ->assertOk()
        ->assertSee('Tesorería')
        ->assertSee('Aún no hay cuentas.');
});

test('no muestra ni usa cuentas de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreign = (new TreasuryAccount)->forceFill([
        'clinic_id' => $other->id,
        'name' => 'Cuenta remota',
        'kind' => 'bank',
        'opening_balance' => '999.00',
        'is_active' => true,
    ]);
    $foreign->save();
    $cash = treasuryAccount('Caja', '50');

    $this->get(route('treasury.index'))->assertOk()->assertDontSee('Cuenta remota');

    Volt::test('pages.treasury.index')
        ->set('transfer', ['from_account_id' => (string) $cash->id, 'to_account_id' => (string) $foreign->id, 'amount' => '10', 'memo' => '', 'at' => ''])
        ->call('doTransfer')
        ->assertHasErrors(['transfer.to_account_id']);

    expect(TreasuryEntry::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('no toca la caja: tesorería no agrega columnas ni filas a las sesiones de caja', function () {
    $cash = treasuryAccount('Caja', '100');
    $bank = treasuryAccount('Banco');
    $this->treasury->transfer($cash, $bank, '25');

    expect(Schema::hasColumn('cash_sessions', 'treasury_account_id'))->toBeFalse()
        ->and(CashSession::query()->count())->toBe(0);
});
