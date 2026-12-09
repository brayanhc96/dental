<?php

namespace App\Services;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Support\ClinicClock;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    /**
     * Registra un gasto de la clínica del usuario autenticado.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): Expense
    {
        $valid = $this->validated($data);

        return Expense::query()->create([
            ...$this->attributes($valid),
            'recorded_by' => auth()->id(),
        ]);
    }

    /**
     * Corrige un gasto vigente con las mismas reglas del alta. Uno anulado no se edita.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data): Expense
    {
        if ($expense->isVoided()) {
            throw ValidationException::withMessages(['expense' => 'Un gasto anulado no se puede editar.']);
        }

        $expense->fill($this->attributes($this->validated($data)))->save();

        return $expense;
    }

    /**
     * Total vigente por rubro de un mes calendario (no depende de los filtros de la lista).
     *
     * @return Collection<string, Money> clave = valor de ExpenseCategory
     */
    public function totalsByCategoryForMonth(int $year, int $month): Collection
    {
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = Carbon::createFromFormat('Y-m-d', $start)->endOfMonth()->toDateString();

        return Expense::query()->valid()
            ->whereBetween('expense_date', [$start, $end])
            ->toBase()
            ->selectRaw('category, COALESCE(SUM(amount), 0) AS total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->map(fn ($total) => Money::of((string) $total));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data): array
    {
        $valid = Validator::make($data, [
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.ClinicClock::today()->toDateString()],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'description' => ['required', 'string', 'max:200'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'document_number' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_recurring' => ['sometimes', 'boolean'],
        ], [
            'expense_date.before_or_equal' => 'La fecha del gasto no puede ser futura.',
            'amount.regex' => 'Ingresa un monto válido (por ejemplo 120.50).',
        ], [
            'expense_date' => 'fecha',
            'category' => 'rubro',
            'description' => 'descripción',
            'supplier_name' => 'proveedor',
            'document_number' => 'comprobante',
            'amount' => 'monto',
            'method' => 'método de pago',
            'notes' => 'notas',
            'is_recurring' => 'gasto fijo',
        ])->validate();

        $valid['amount'] = Money::of((string) $valid['amount']);

        if ($valid['amount']->isZero()) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
        }

        return $valid;
    }

    /**
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    private function attributes(array $valid): array
    {
        return [
            'expense_date' => $valid['expense_date'],
            'category' => $valid['category'],
            'description' => trim((string) $valid['description']),
            'supplier_name' => $this->blankToNull($valid['supplier_name'] ?? null),
            'document_number' => $this->blankToNull($valid['document_number'] ?? null),
            'amount' => $valid['amount'],
            'method' => $valid['method'],
            'notes' => $this->blankToNull($valid['notes'] ?? null),
            'is_recurring' => (bool) ($valid['is_recurring'] ?? false),
        ];
    }

    /**
     * Totales vigentes por mes (más reciente primero) de la consulta dada.
     *
     * @param  Builder<Expense>  $query  ya filtrada y aislada por clínica
     * @return Collection<string, Money> clave «AAAA-MM»
     */
    public function monthlyTotals(Builder $query, int $limit = 12): Collection
    {
        return (clone $query)->valid()
            ->reorder()
            ->toBase()
            ->selectRaw('YEAR(expense_date) AS y, MONTH(expense_date) AS m, COALESCE(SUM(amount), 0) AS total')
            ->groupByRaw('YEAR(expense_date), MONTH(expense_date)')
            ->orderByRaw('YEAR(expense_date) DESC, MONTH(expense_date) DESC')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (object $row) => [
                sprintf('%04d-%02d', (int) $row->y, (int) $row->m) => Money::of((string) $row->total),
            ]);
    }

    /** Anula un gasto (queda en el historial, fuera de los totales). */
    public function void(Expense $expense, string $reason): Expense
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['voidReason' => 'Indica el motivo de la anulación.']);
        }

        if ($expense->isVoided()) {
            throw ValidationException::withMessages(['voidReason' => 'Este gasto ya está anulado.']);
        }

        $expense->forceFill([
            'voided_at' => now(),
            'voided_by' => auth()->id(),
            'void_reason' => mb_substr($reason, 0, 200),
        ])->save();

        return $expense;
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
