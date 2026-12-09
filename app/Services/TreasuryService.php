<?php

namespace App\Services;

use App\Enums\TreasuryAccountKind;
use App\Enums\TreasuryEntryKind;
use App\Exceptions\DomainRuleException;
use App\Models\TreasuryAccount;
use App\Models\TreasuryEntry;
use App\Support\ClinicClock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tesorería: cuentas de caja/banco, transferencias y correcciones manuales.
 *
 * El libro solo crece: el dinero se mueve con dos patas que comparten `group_id` (transferencia) o con
 * una corrección con concepto obligatorio. El saldo siempre se calcula (saldo inicial + movimientos con
 * signo), nunca se guarda. Un saldo negativo se permite y se muestra en rojo (sin bloqueo de sobregiro).
 * El asiento automático de cobros, gastos o cierres de caja queda fuera, igual que en la referencia.
 */
final class TreasuryService
{
    /** Tolerancia por desfase de reloj para fechas escritas a mano. */
    public const CLOCK_SKEW_MINUTES = 5;

    public const STATEMENT_LIMIT = 100;

    public const STATEMENT_MAX = 500;

    private const AMOUNT_REGEX = '/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /** @return Collection<int, TreasuryAccount> */
    public function accounts(): Collection
    {
        return TreasuryAccount::query()->orderBy('name')->get();
    }

    /**
     * Saldo de todas las cuentas de la clínica en una sola consulta agregada.
     *
     * @return array<int, Money> id de cuenta → saldo
     */
    public function balances(): array
    {
        $outflows = TreasuryEntryKind::outflowValues();
        $placeholders = implode(',', array_fill(0, count($outflows), '?'));

        $sums = TreasuryEntry::query()
            ->selectRaw("account_id, COALESCE(SUM(CASE WHEN kind IN ($placeholders) THEN -amount ELSE amount END), 0) AS total", $outflows)
            ->groupBy('account_id')
            ->pluck('total', 'account_id');

        $balances = [];

        foreach ($this->accounts() as $account) {
            $balances[$account->id] = $account->opening_balance->plus((string) ($sums[$account->id] ?? '0'));
        }

        return $balances;
    }

    public function balance(TreasuryAccount $account): Money
    {
        return $this->balances()[$account->id] ?? $account->opening_balance;
    }

    /**
     * @param  array<string, mixed>  $data  name, kind, opening_balance
     */
    public function createAccount(array $data): TreasuryAccount
    {
        $data['opening_balance'] = $this->normalizeAmount($data['opening_balance'] ?? '');

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['required', Rule::enum(TreasuryAccountKind::class)],
            'opening_balance' => ['nullable', 'regex:'.self::AMOUNT_REGEX],
        ], [
            'opening_balance.regex' => 'Ingresa un saldo inicial válido (por ejemplo 1500.00).',
        ], [
            'name' => 'nombre de la cuenta',
            'kind' => 'tipo',
            'opening_balance' => 'saldo inicial',
        ])->validate();

        return $this->guardDuplicateName(function () use ($valid): TreasuryAccount {
            $account = TreasuryAccount::query()->create([
                'name' => trim((string) $valid['name']),
                'kind' => $valid['kind'],
                'opening_balance' => Money::of(($valid['opening_balance'] ?? '') === '' ? '0' : (string) $valid['opening_balance']),
                'is_active' => true,
            ]);

            $this->audit->log('treasury.account_created', $account, [], [
                'name' => $account->name,
                'kind' => $account->kind->value,
                'opening_balance' => (string) $account->opening_balance,
            ]);

            return $account;
        });
    }

    /**
     * Renombrar o activar/desactivar. Solo se cambian las claves presentes.
     *
     * @param  array<string, mixed>  $data  name?, is_active?
     */
    public function updateAccount(TreasuryAccount $account, array $data): TreasuryAccount
    {
        $valid = Validator::make($data, [
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], ['name' => 'nombre de la cuenta'])->validate();

        if (array_key_exists('name', $valid)) {
            $valid['name'] = trim((string) $valid['name']);
        }

        return $this->guardDuplicateName(function () use ($account, $valid): TreasuryAccount {
            $old = $account->only(array_keys($valid));
            $account->update($valid);
            $this->audit->log('treasury.account_updated', $account, $old, $valid);

            return $account->fresh() ?? $account;
        });
    }

    /** Solo se borra una cuenta sin movimientos; con historial hay que desactivarla. */
    public function deleteAccount(TreasuryAccount $account): void
    {
        if ($account->entries()->exists()) {
            throw new DomainRuleException('La cuenta tiene movimientos: desactívala en lugar de eliminarla.');
        }

        $this->audit->log('treasury.account_deleted', $account, ['name' => $account->name]);
        $account->delete();
    }

    /**
     * Transferencia: dos patas (salida y entrada) con el mismo `group_id`.
     *
     * @return array{0: TreasuryEntry, 1: TreasuryEntry}
     */
    public function transfer(TreasuryAccount $from, TreasuryAccount $to, string $amount, ?string $memo = null, ?string $at = null): array
    {
        if ($from->is($to)) {
            throw new DomainRuleException('La cuenta origen y la cuenta destino deben ser distintas.', 'to_account_id');
        }

        foreach ([$from, $to] as $account) {
            $this->ensureActive($account);
        }

        $money = $this->validatedAmount($amount);
        $memo = $this->validatedMemo($memo, required: false);
        $stamp = $this->stamp($at);
        $groupId = (string) Str::uuid();
        $userId = auth()->id();

        /** @var array{0: TreasuryEntry, 1: TreasuryEntry} $legs */
        $legs = DB::transaction(function () use ($from, $to, $money, $memo, $stamp, $groupId, $userId): array {
            $legs = [];

            foreach ([[$from, TreasuryEntryKind::TransferOut], [$to, TreasuryEntryKind::TransferIn]] as [$account, $kind]) {
                $legs[] = TreasuryEntry::query()->create([
                    'account_id' => $account->id,
                    'group_id' => $groupId,
                    'kind' => $kind,
                    'amount' => $money,
                    'at' => $stamp,
                    'memo' => $memo,
                    'created_by' => $userId,
                ]);
            }

            $this->audit->log('treasury.transferred', $legs[0], [], [
                'group_id' => $groupId,
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => (string) $money,
            ]);

            return $legs;
        });

        return $legs;
    }

    /** Corrección manual de una cuenta. El concepto es obligatorio: no hay ajustes de dinero silenciosos. */
    public function correct(TreasuryAccount $account, string $amount, string $direction, ?string $memo, ?string $at = null): TreasuryEntry
    {
        $this->ensureActive($account);

        if (! in_array($direction, ['in', 'out'], true)) {
            throw new DomainRuleException('Elige si la corrección es de entrada o de salida.', 'direction');
        }

        $money = $this->validatedAmount($amount);
        $memo = $this->validatedMemo($memo, required: true);
        $stamp = $this->stamp($at);

        return DB::transaction(function () use ($account, $money, $direction, $memo, $stamp): TreasuryEntry {
            $entry = TreasuryEntry::query()->create([
                'account_id' => $account->id,
                'group_id' => (string) Str::uuid(),
                'kind' => $direction === 'in' ? TreasuryEntryKind::CorrectionIn : TreasuryEntryKind::CorrectionOut,
                'amount' => $money,
                'at' => $stamp,
                'memo' => $memo,
                'created_by' => auth()->id(),
            ]);

            $this->audit->log('treasury.corrected', $entry, [], [
                'account_id' => $account->id,
                'amount' => (string) $money,
                'direction' => $direction,
                'memo' => $memo,
            ]);

            return $entry;
        });
    }

    /**
     * Movimientos de una cuenta, del más reciente al más antiguo.
     *
     * @return Collection<int, TreasuryEntry>
     */
    public function statement(TreasuryAccount $account, int $limit = self::STATEMENT_LIMIT): Collection
    {
        return $account->entries()
            ->with('creator:id,name')
            ->orderByDesc('at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, self::STATEMENT_MAX)))
            ->get();
    }

    /**
     * Coma decimal (como la referencia): «25,50» → «25.50» y «1.234,50» → «1234.50». Sin coma se respeta tal
     * cual, así que «1,234.50» (miles con coma, uso peruano) se rechaza como monto inválido, nunca se malinterpreta.
     */
    public function normalizeAmount(mixed $raw): string
    {
        $raw = trim((string) $raw);

        return str_contains($raw, ',') ? str_replace(',', '.', str_replace('.', '', $raw)) : $raw;
    }

    private function ensureActive(TreasuryAccount $account): void
    {
        if (! $account->is_active) {
            throw new DomainRuleException("La cuenta «{$account->name}» está desactivada.");
        }
    }

    private function validatedAmount(string $amount): Money
    {
        $amount = $this->normalizeAmount($amount);

        if ($amount === '') {
            throw new DomainRuleException('Ingresa el monto.', 'amount');
        }

        if (preg_match(self::AMOUNT_REGEX, $amount) !== 1) {
            throw new DomainRuleException('Ingresa un monto válido (por ejemplo 120.50).', 'amount');
        }

        $money = Money::of($amount);

        if ($money->isZero()) {
            throw new DomainRuleException('El monto debe ser mayor que cero.', 'amount');
        }

        return $money;
    }

    private function validatedMemo(?string $memo, bool $required): ?string
    {
        $memo = trim((string) $memo);

        if ($memo === '') {
            if ($required) {
                throw new DomainRuleException('Escribe el concepto de la corrección.', 'memo');
            }

            return null;
        }

        if (mb_strlen($memo) > 500) {
            throw new DomainRuleException('El concepto no puede pasar de 500 caracteres.', 'memo');
        }

        return $memo;
    }

    /** Fecha y hora del movimiento (hora de la clínica) → UTC. Vacío = ahora. No se aceptan fechas futuras. */
    private function stamp(?string $at): CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');

        if ($at === null || trim($at) === '') {
            return $now;
        }

        try {
            $stamp = CarbonImmutable::parse($at, ClinicClock::timezone())->utc();
        } catch (\Throwable) {
            throw new DomainRuleException('La fecha del movimiento no es válida.', 'at');
        }

        if ($stamp->greaterThan($now->addMinutes(self::CLOCK_SKEW_MINUTES))) {
            throw new DomainRuleException('La fecha del movimiento no puede estar en el futuro.', 'at');
        }

        return $stamp;
    }

    /**
     * El nombre único por clínica lo garantiza la base de datos (no se consulta antes de insertar).
     *
     * @param  \Closure(): TreasuryAccount  $write
     */
    private function guardDuplicateName(\Closure $write): TreasuryAccount
    {
        try {
            return DB::transaction(fn (): TreasuryAccount => $write());
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'treasury_accounts_clinic_name_unique')) {
                throw new DomainRuleException('Ya existe una cuenta con ese nombre.', 'name');
            }

            throw $exception;
        }
    }
}
