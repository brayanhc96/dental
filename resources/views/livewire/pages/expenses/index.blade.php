<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Services\ExpenseCsvImporter;
use App\Services\ExpenseService;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'desde', history: true)]
    public string $from = '';

    #[Url(as: 'hasta', history: true)]
    public string $to = '';

    #[Url(as: 'rubro', history: true)]
    public string $category = '';

    /** '' todos · 'fijo' solo gastos fijos · 'variable' el resto. */
    #[Url(as: 'tipo', history: true)]
    public string $kind = '';

    /** @var array<string, string|bool> */
    public array $form = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $csvFile = null;

    /** @var array<int, list<string>> n.º de fila → mensajes */
    public array $importErrors = [];

    public ?int $voidingId = null;

    public string $voidReason = '';

    /** Gasto que se está corrigiendo con el formulario (null = alta nueva). */
    public ?int $editingId = null;

    /** Mes del resumen por rubro («AAAA-MM»); independiente de los filtros de la lista. */
    #[Url(as: 'mes', history: true)]
    public string $month = '';

    /** @var array{total: int, valid: int}|null resultado de «Validar archivo» sin errores */
    public ?array $importPreview = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('expenses.view'), 403);

        [$year, $month] = $this->summaryMonth();
        $this->month = sprintf('%04d-%02d', $year, $month);
        $this->resetForm();
    }

    public function updatedCsvFile(): void
    {
        $this->importErrors = [];
        $this->importPreview = null;
    }

    public function startEdit(int $id): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        $expense = Expense::query()->valid()->findOrFail($id);

        $this->editingId = $expense->id;
        $this->form = [
            'expense_date' => $expense->expense_date->toDateString(),
            'category' => $expense->category->value,
            'description' => $expense->description,
            'supplier_name' => (string) $expense->supplier_name,
            'document_number' => (string) $expense->document_number,
            'amount' => (string) $expense->amount,
            'method' => $expense->method->value,
            'notes' => (string) $expense->notes,
            'is_recurring' => $expense->is_recurring,
        ];
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'category', 'kind'], true)) {
            $this->resetPage();
        }
    }

    private function resetForm(): void
    {
        $this->form = [
            'expense_date' => ClinicClock::today()->toDateString(),
            'category' => '',
            'description' => '',
            'supplier_name' => '',
            'document_number' => '',
            'amount' => '',
            'method' => PaymentMethod::Cash->value,
            'notes' => '',
            'is_recurring' => false,
        ];
    }

    public function save(ExpenseService $expenses): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        try {
            if ($this->editingId !== null) {
                $expenses->update(Expense::query()->findOrFail($this->editingId), $this->form);
            } else {
                $expenses->register($this->form);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => ['form.'.$key => $messages])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Gasto actualizado.' : 'Gasto registrado.';
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetForm();
        session()->flash('status', $message);
    }

    /** Revisa el CSV sin guardar nada: cuántas filas hay, cuántas son válidas y qué filas fallan. */
    public function previewImport(ExpenseCsvImporter $importer): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        $this->importErrors = [];
        $this->importPreview = null;
        $this->validateCsvFile();

        $result = $importer->preview($this->csvFile->getRealPath());

        if ($result['errors'] !== []) {
            $this->importErrors = $result['errors'];

            return;
        }

        $this->importPreview = ['total' => $result['total'], 'valid' => $result['valid']];
    }

    private function validateCsvFile(): void
    {
        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [
            'csvFile.required' => 'Elige un archivo CSV.',
            'csvFile.mimes' => 'El archivo debe ser CSV (separado por comas o punto y coma).',
            'csvFile.max' => 'El archivo no puede pesar más de 2 MB.',
        ]);
    }

    /** @return array{0: int, 1: int} año y mes del resumen por rubro */
    private function summaryMonth(): array
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $this->month, $m)) {
            return [(int) $m[1], (int) $m[2]];
        }

        $today = ClinicClock::today();

        return [$today->year, $today->month];
    }

    public function import(ExpenseCsvImporter $importer): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        $this->importErrors = [];
        $this->importPreview = null;
        $this->validateCsvFile();

        $result = $importer->import($this->csvFile->getRealPath());

        if ($result['errors'] !== []) {
            $this->importErrors = $result['errors'];

            return;
        }

        $this->csvFile = null;
        $this->resetPage();
        session()->flash('status', $result['created'] === 1 ? 'Se importó 1 gasto.' : 'Se importaron '.$result['created'].' gastos.');
    }

    public function startVoid(int $id): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        $this->voidingId = Expense::query()->valid()->findOrFail($id)->id;
        $this->voidReason = '';
        $this->resetErrorBag();
    }

    public function cancelVoid(): void
    {
        $this->voidingId = null;
        $this->voidReason = '';
    }

    public function confirmVoid(ExpenseService $expenses): void
    {
        abort_unless(auth()->user()?->can('expenses.manage'), 403);

        $expense = Expense::query()->findOrFail($this->voidingId);
        $expenses->void($expense, $this->voidReason);

        if ($this->editingId === $expense->id) {
            $this->cancelEdit();
        }

        $this->cancelVoid();
        session()->flash('status', 'Gasto anulado.');
    }

    /** @return list<string> */
    private function rangeErrors(): array
    {
        $errors = [];

        foreach (['from' => $this->from, 'to' => $this->to] as $key => $value) {
            if ($value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $errors[] = $key === 'from' ? 'La fecha «desde» no es válida.' : 'La fecha «hasta» no es válida.';
            }
        }

        if ($errors === [] && $this->from !== '' && $this->to !== '' && $this->from > $this->to) {
            $errors[] = 'La fecha «desde» es posterior a «hasta».';
        }

        return $errors;
    }

    /** Consulta base: aislada por clinic_id mediante BelongsToClinic. */
    private function query(): \Illuminate\Database\Eloquent\Builder
    {
        $query = Expense::query();

        if ($this->from !== '') {
            $query->whereDate('expense_date', '>=', $this->from);
        }

        if ($this->to !== '') {
            $query->whereDate('expense_date', '<=', $this->to);
        }

        if (ExpenseCategory::tryFrom($this->category) !== null) {
            $query->where('category', $this->category);
        }

        if ($this->kind === 'fijo') {
            $query->where('is_recurring', true);
        } elseif ($this->kind === 'variable') {
            $query->where('is_recurring', false);
        }

        return $query;
    }

    public function with(ExpenseService $service): array
    {
        $rangeErrors = $this->rangeErrors();
        $base = $rangeErrors === [] ? $this->query() : null;

        $byCategory = $base
            ? (clone $base)->valid()->selectRaw('category, COALESCE(SUM(amount), 0) AS total')->groupBy('category')->pluck('total', 'category')
            : collect();

        [$year, $monthNumber] = $this->summaryMonth();

        return [
            'summaryMonthLabel' => \Illuminate\Support\Carbon::create($year, $monthNumber, 1)->translatedFormat('F Y'),
            'monthByCategory' => $service->totalsByCategoryForMonth($year, $monthNumber)->map(fn (Money $value) => MoneyFormatter::format($value)),
            'rangeErrors' => $rangeErrors,
            'expenses' => $base?->with('recorder:id,name')->orderByDesc('expense_date')->orderByDesc('id')->paginate(20) ?? collect(),
            'total' => MoneyFormatter::format(Money::of((string) $byCategory->reduce(fn ($carry, $value) => Money::of($carry)->plus((string) $value), Money::zero()))),
            'byCategory' => $byCategory->map(fn ($value) => MoneyFormatter::format(Money::of((string) $value))),
            'byMonth' => $base ? $service->monthlyTotals($base)->map(fn (Money $value) => MoneyFormatter::format($value)) : collect(),
            'categories' => ExpenseCategory::cases(),
            'methods' => PaymentMethod::cases(),
            'canManage' => (bool) auth()->user()?->can('expenses.manage'),
            'hasFilters' => $this->from !== '' || $this->to !== '' || $this->category !== '' || $this->kind !== '',
        ];
    }
}; ?>

<div>
    <x-page-header title="Gastos" subtitle="Egresos del consultorio: insumos, laboratorio, alquiler, servicios y otros." />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar gasto' : 'Registrar gasto' }}" novalidate>
            @if ($editingId !== null)
                <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4" data-testid="editando-gasto">
                    <p class="text-sm font-semibold text-ink">Editando un gasto registrado</p>
                    <button type="button" class="btn-ghost text-sm" wire:click="cancelEdit">Cancelar edición</button>
                </div>
                @error('form.expense')<p class="field-error sm:col-span-2 nav:col-span-4" role="alert">{{ $message }}</p>@enderror
            @endif
            <x-input name="form.expense_date" type="date" label="Fecha" wire:model="form.expense_date" />
            <x-select name="form.category" label="Rubro" wire:model="form.category">
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-money name="form.amount" label="Monto" wire:model="form.amount" />
            <x-select name="form.method" label="Método de pago" wire:model="form.method" :placeholder="null">
                @foreach ($methods as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <div class="sm:col-span-2">
                <x-input name="form.description" label="Descripción" wire:model="form.description" />
            </div>
            <x-input name="form.supplier_name" label="Proveedor" hint="Opcional." wire:model="form.supplier_name" />
            <x-input name="form.document_number" label="Comprobante" hint="Boleta o factura. Opcional." wire:model="form.document_number" />
            <div class="sm:col-span-2 nav:col-span-3">
                <x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" />
            </div>
            <div class="flex flex-col justify-end gap-3">
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model="form.is_recurring" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                    Gasto fijo (se repite cada mes)
                </label>
                <button type="submit" class="btn-primary w-full" data-testid="guardar-gasto">{{ $editingId !== null ? 'Guardar cambios' : 'Registrar gasto' }}</button>
            </div>
        </form>

        <details wire:ignore.self class="card mb-4 p-4" @if ($importErrors !== []) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-ink">Importar gastos desde CSV</summary>
            <form wire:submit="import" class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end" aria-label="Importar gastos" novalidate enctype="multipart/form-data">
                <div>
                    <label for="expenses-csv" class="field-label">Archivo CSV (máximo 2 MB y {{ \App\Services\ExpenseCsvImporter::MAX_ROWS }} filas)</label>
                    <input id="expenses-csv" type="file" wire:model="csvFile" accept=".csv,text/csv,text/plain" class="field py-2">
                    <div wire:loading wire:target="csvFile" class="mt-1 text-sm text-mute" role="status">Cargando archivo…</div>
                    @error('csvFile')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-outline" wire:click="previewImport" wire:loading.attr="disabled" wire:target="csvFile,previewImport,import">Validar archivo</button>
                    <button type="submit" class="btn-outline" wire:loading.attr="disabled" wire:target="csvFile,previewImport,import">Importar</button>
                </div>
            </form>
            @if ($importPreview !== null)
                <p class="mt-3 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="vista-previa-importacion">
                    Archivo revisado, no se guardó nada: {{ $importPreview['total'] }} {{ $importPreview['total'] === 1 ? 'fila' : 'filas' }}, {{ $importPreview['valid'] }} {{ $importPreview['valid'] === 1 ? 'válida' : 'válidas' }}, sin errores. Pulsa «Importar» para guardarlas.
                </p>
            @endif
            <p class="field-hint mt-2">
                Primera fila con los nombres de columna. Obligatorias: <strong>fecha</strong> (dd/mm/aaaa), <strong>rubro</strong>, <strong>descripcion</strong> y <strong>monto</strong>.
                Opcionales: metodo («Otro» si se deja vacío), proveedor, comprobante, notas y fijo (sí/no).
                También acepta cabeceras en inglés (expense_date, category, description, amount).
                «Validar archivo» revisa sin guardar. Si una fila tiene errores no se importa ninguna.
            </p>
            @if ($importErrors !== [])
                <div class="mt-3 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert" data-testid="errores-importacion">
                    <p class="font-semibold">No se importó ningún gasto. Corrige estas filas y vuelve a subir el archivo:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($importErrors as $line => $messages)
                            <li>Fila {{ $line }}: {{ implode(' ', $messages) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </details>
    @endif

    <section class="card mb-4 p-4" aria-labelledby="resumen-mes-titulo">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="resumen-mes-titulo" class="text-sm font-semibold text-ink">Gastos de {{ $summaryMonthLabel }} por rubro</h2>
            <div class="w-full sm:w-48">
                <x-input name="month" type="month" label="Mes" wire:model.live="month" />
            </div>
        </div>
        @if ($monthByCategory->isEmpty())
            <p class="mt-2 text-sm text-mute">Sin gastos vigentes en este mes.</p>
        @else
            <ul class="mt-3 flex flex-wrap gap-2" data-testid="gastos-mes-por-rubro">
                @foreach ($categories as $option)
                    @if ($monthByCategory->has($option->value))
                        <li class="rounded-full border border-line px-3 py-1 text-xs text-ink-2">{{ $option->label() }}: <span class="font-semibold tabular-nums text-ink">{{ $monthByCategory[$option->value] }}</span></li>
                    @endif
                @endforeach
            </ul>
        @endif
    </section>

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" role="search" aria-label="Filtrar gastos" novalidate>
        <x-input name="from" type="date" label="Desde" wire:model.live.debounce.300ms="from" />
        <x-input name="to" type="date" label="Hasta" wire:model.live.debounce.300ms="to" />
        <x-select name="category" label="Rubro" wire:model.live="category" :placeholder="null">
            <option value="">Todos</option>
            @foreach ($categories as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <x-select name="kind" label="Tipo" wire:model.live="kind" :placeholder="null">
            <option value="">Todos</option>
            <option value="fijo">Fijos</option>
            <option value="variable">Variables</option>
        </x-select>
    </form>

    @foreach ($rangeErrors as $error)
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $error }}</p>
    @endforeach

    @if ($rangeErrors === [])
        <div class="card mb-4 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-ink-2">Total vigente en el filtro: <span class="font-bold tabular-nums text-ink" data-testid="total-gastos">{{ $total }}</span></p>
                @if ($hasFilters)
                    <button type="button" class="btn-ghost text-sm" wire:click="$set('from', ''); $set('to', ''); $set('category', ''); $set('kind', '')">Limpiar filtros</button>
                @endif
            </div>
            @if ($byCategory->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-xs text-mute">
                    @foreach ($categories as $option)
                        @if ($byCategory->has($option->value))
                            <li>{{ $option->label() }}: <span class="tabular-nums text-ink">{{ $byCategory[$option->value] }}</span></li>
                        @endif
                    @endforeach
                </ul>
            @endif
            @if ($byMonth->isNotEmpty())
                <div class="mt-3 border-t border-line pt-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-mute">Total por mes{{ $byMonth->count() >= 12 ? ' (últimos 12)' : '' }}</p>
                    <ul class="mt-1 flex flex-wrap gap-x-6 gap-y-1 text-xs text-mute" data-testid="gastos-por-mes">
                        @foreach ($byMonth as $month => $amount)
                            <li>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $month.'-01')->translatedFormat('F Y') }}: <span class="tabular-nums text-ink">{{ $amount }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        @if ($voidingId !== null)
            <form wire:submit="confirmVoid" class="card mb-4 grid gap-3 p-4 sm:grid-cols-[1fr_auto_auto] sm:items-end" aria-label="Anular gasto">
                <x-input name="voidReason" label="Motivo de la anulación" wire:model="voidReason" />
                <button type="submit" class="btn-danger">Anular gasto</button>
                <button type="button" class="btn-outline" wire:click="cancelVoid">Cancelar</button>
            </form>
        @endif

        @if ($expenses->isEmpty())
            <div class="card">
                <x-empty-state icon="ph-wallet" title="No hay gastos con estos filtros">
                    Registra un gasto o prueba con otro rango de fechas.
                </x-empty-state>
            </div>
        @else
            <div class="card overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <caption class="sr-only">Gastos del consultorio</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                            <th scope="col" class="px-4 py-3 font-medium">Rubro</th>
                            <th scope="col" class="px-4 py-3 font-medium">Descripción</th>
                            <th scope="col" class="px-4 py-3 font-medium">Método</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Monto</th>
                            <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                            <tr class="border-t border-line" wire:key="expense-{{ $expense->id }}">
                                <td class="px-4 py-3 tabular-nums">{{ $expense->expense_date->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">
                                    {{ $expense->category->label() }}
                                    @if ($expense->is_recurring)
                                        <p class="text-xs text-mute">Fijo</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-medium text-ink">{{ $expense->description }}</span>
                                    @if ($expense->supplier_name || $expense->document_number)
                                        <p class="text-xs text-mute">{{ collect([$expense->supplier_name, $expense->document_number])->filter()->implode(' · ') }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $expense->method->label() }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($expense->amount) }}</td>
                                <td class="px-4 py-3">
                                    @if ($expense->isVoided())
                                        <span title="{{ $expense->void_reason }}">Anulado</span>
                                    @else
                                        Vigente
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canManage && ! $expense->isVoided())
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $expense->id }})">Editar</button>
                                            <button type="button" class="btn-ghost text-sm" wire:click="startVoid({{ $expense->id }})">Anular</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $expenses->links() }}</div>
        @endif
    @endif
</div>
