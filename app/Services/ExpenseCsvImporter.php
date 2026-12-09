<?php

namespace App\Services;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Importa gastos desde CSV (separador «;» o «,», UTF-8, con o sin BOM).
 *
 * Todo o nada: si una fila falla no se guarda ninguna, para que reintentar no duplique gastos.
 * Cada fila pasa por ExpenseService::register (mismas reglas que el formulario).
 */
class ExpenseCsvImporter
{
    public const MAX_ROWS = 1000;

    /** Cabecera normalizada → campo del gasto. */
    private const COLUMNS = [
        'fecha' => 'expense_date',
        'rubro' => 'category',
        'categoria' => 'category',
        'descripcion' => 'description',
        'monto' => 'amount',
        'importe' => 'amount',
        'metodo' => 'method',
        'metodo de pago' => 'method',
        'proveedor' => 'supplier_name',
        'comprobante' => 'document_number',
        'notas' => 'notes',
        'fijo' => 'is_recurring',
        // Cabeceras en inglés (mismo contrato de columnas que DentalPin).
        'expense_date' => 'expense_date',
        'date' => 'expense_date',
        'category' => 'category',
        'description' => 'description',
        'amount' => 'amount',
        'method' => 'method',
        'supplier' => 'supplier_name',
        'notes' => 'notes',
    ];

    /** Nombres alternativos de rubro (normalizados) → código. */
    private const CATEGORY_ALIASES = [
        'salaries' => 'payroll',
        'salarios' => 'payroll',
        'sueldos' => 'payroll',
        'seguro' => 'insurance',
        'mantenimiento' => 'maintenance',
        'material' => 'supplies',
        'insumos' => 'supplies',
        'otro' => 'other',
        // Etiqueta anterior del rubro equipos (antes de separar mantenimiento).
        'equipos y mantenimiento' => 'equipment',
    ];

    private const REQUIRED = ['expense_date', 'category', 'description', 'amount'];

    public function __construct(private readonly ExpenseService $expenses) {}

    /**
     * @return array{created: int, errors: array<int, list<string>>} errores por n.º de línea del archivo
     */
    public function import(string $path): array
    {
        $result = $this->process($path, commit: true);

        return ['created' => $result['created'], 'errors' => $result['errors']];
    }

    /**
     * Valida el archivo sin guardar nada (todo se revierte) y cuenta filas.
     *
     * @return array{total: int, valid: int, created: int, errors: array<int, list<string>>}
     */
    public function preview(string $path): array
    {
        return $this->process($path, commit: false);
    }

    /**
     * @return array{total: int, valid: int, created: int, errors: array<int, list<string>>}
     */
    private function process(string $path, bool $commit): array
    {
        $fail = fn (string $message): array => ['total' => 0, 'valid' => 0, 'created' => 0, 'errors' => [1 => [$message]]];

        $rows = $this->read($path);

        if ($rows === []) {
            return $fail('El archivo no tiene filas de gastos.');
        }

        $header = array_shift($rows);
        $map = [];

        foreach ($header as $index => $title) {
            $field = self::COLUMNS[$this->normalize($title)] ?? null;

            if ($field !== null && ! in_array($field, $map, true)) {
                $map[$index] = $field;
            }
        }

        $missing = array_diff(self::REQUIRED, $map);

        if ($missing !== []) {
            return $fail('Faltan columnas obligatorias en la cabecera: fecha, rubro, descripcion y monto.');
        }

        if (count($rows) > self::MAX_ROWS) {
            return $fail('El archivo supera el máximo de '.self::MAX_ROWS.' filas.');
        }

        $errors = [];
        $total = 0;
        $valid = 0;

        DB::beginTransaction();

        try {
            foreach ($rows as $offset => $cells) {
                $line = $offset + 2;

                if (collect($cells)->every(fn ($cell) => trim((string) $cell) === '')) {
                    continue;
                }

                $total++;
                $data = [];
                foreach ($map as $index => $field) {
                    $data[$field] = trim((string) ($cells[$index] ?? ''));
                }

                try {
                    $this->expenses->register($this->toInput($data));
                    $valid++;
                } catch (ValidationException $e) {
                    $errors[$line] = array_values(array_merge(...array_values($e->errors())));
                }
            }

            if (! $commit || $errors !== [] || $valid === 0) {
                DB::rollBack();

                if ($total === 0) {
                    return $fail('El archivo no tiene filas de gastos.');
                }

                return ['total' => $total, 'valid' => $valid, 'created' => 0, 'errors' => $errors];
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return ['total' => $total, 'valid' => $valid, 'created' => $valid, 'errors' => []];
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function toInput(array $data): array
    {
        return [
            'expense_date' => $this->date($data['expense_date']),
            'category' => self::CATEGORY_ALIASES[$this->normalize($data['category'])] ?? $this->enumValue(ExpenseCategory::class, $data['category']),
            'description' => $data['description'],
            'amount' => $this->amount($data['amount']),
            'method' => ($data['method'] ?? '') === '' ? PaymentMethod::Other->value : $this->enumValue(PaymentMethod::class, $data['method']),
            'supplier_name' => $data['supplier_name'] ?? '',
            'document_number' => $data['document_number'] ?? '',
            'notes' => $data['notes'] ?? '',
            'is_recurring' => in_array($this->normalize($data['is_recurring'] ?? ''), ['si', 's', 'x', '1', 'true'], true),
        ];
    }

    /** dd/mm/aaaa (Perú) o aaaa-mm-dd → aaaa-mm-dd; lo demás pasa tal cual para que falle la validación. */
    private function date(string $value): string
    {
        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return $value;
    }

    /** Acepta «S/ 1,200.50», «1200.50» o «1200,50». */
    private function amount(string $value): string
    {
        $value = str_replace([' ', "\u{00A0}"], '', preg_replace('#^s/\.?#i', '', trim($value)) ?? '');

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $value)) {
            return str_replace(',', '', $value);
        }

        if (preg_match('/^\d+,\d{1,2}$/', $value)) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }

    /**
     * Valor del enum por su código o por su etiqueta en pantalla (sin tildes ni mayúsculas).
     *
     * @param  class-string<ExpenseCategory>|class-string<PaymentMethod>  $enum
     */
    private function enumValue(string $enum, string $value): string
    {
        $needle = $this->normalize($value);

        foreach ($enum::cases() as $case) {
            if ($needle === $case->value || $needle === $this->normalize($case->label())) {
                return $case->value;
            }
        }

        return $value;
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->squish()->toString();
    }

    /** @return list<list<string|null>> */
    private function read(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];
        // Las filas en blanco se conservan para que el n.º de fila del error coincida con la hoja.
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $rows[] = $cells;
        }

        while ($rows !== [] && $rows[array_key_last($rows)] === [null]) {
            array_pop($rows);
        }
        fclose($stream);

        return $rows;
    }
}
