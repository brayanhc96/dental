<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\ClinicClock;
use App\Support\Money;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

/**
 * Exportación para el contador (réplica de accounting_export de DentalPin).
 *
 * DentalPin exporta facturas y los cobros asignados a ellas. Aquí aún no hay comprobantes electrónicos
 * (SUNAT pendiente de OSE/PSE), así que el paquete trae los cobros a pacientes y los gastos del periodo:
 * `cobros.csv` + `gastos.csv` dentro de un ZIP. Sin tablas propias: solo lee pagos y gastos.
 *
 * - Fechas de cobro en hora de Lima (paid_at está en UTC), mismo rango que Reportes.
 * - Estados exportables: vigente y anulado (columna «estado»). Los totales solo suman lo vigente.
 * - Separador «,» con punto decimal o «;» con coma decimal (Excel en español).
 * - Textos protegidos contra fórmulas; los importes se mantienen como número.
 */
final class AccountingExportService
{
    public const STATUSES = ['vigente', 'anulado'];

    public const SAMPLE_SIZE = 10;

    public const PAYMENT_HEADERS = ['numero', 'fecha_pago', 'paciente', 'documento', 'importe', 'metodo', 'referencia', 'estado'];

    public const EXPENSE_HEADERS = ['fecha', 'rubro', 'descripcion', 'proveedor', 'comprobante', 'importe', 'metodo', 'tipo', 'estado'];

    /**
     * Normaliza los estados pedidos a la lista blanca; vacío = todos (como DentalPin).
     *
     * @param  array<int, mixed>|null  $statuses
     * @return list<string>
     */
    public static function statuses(?array $statuses): array
    {
        $allowed = array_values(array_intersect(self::STATUSES, array_map('strval', $statuses ?? [])));

        return $allowed === [] ? self::STATUSES : $allowed;
    }

    /**
     * @param  list<string>  $statuses
     * @return list<array<string, Money|string>>
     */
    public function paymentRows(?string $from, ?string $to, array $statuses): array
    {
        $query = Payment::query()->with('patient')->orderBy('paid_at')->orderBy('id');

        if ($from !== null) {
            $query->where('paid_at', '>=', ClinicClock::fromLocal($from, '00:00'));
        }

        if ($to !== null) {
            $query->where('paid_at', '<', ClinicClock::fromLocal($to, '00:00')->addDay());
        }

        $wanted = array_map(fn (string $s) => $s === 'vigente' ? PaymentStatus::Valid->value : PaymentStatus::Voided->value, $statuses);
        $query->whereIn('status', $wanted);

        return $query->get()->map(function (Payment $payment): array {
            $patient = $payment->patient;

            return [
                'numero' => $payment->number,
                'fecha_pago' => ClinicClock::toLocal($payment->paid_at)->format('d/m/Y'),
                'paciente' => $patient->full_name ?? '',
                'documento' => $patient->document_number ?? '',
                'importe' => $payment->amount,
                'metodo' => $payment->method->label(),
                'referencia' => $payment->reference ?? '',
                'estado' => $payment->isValid() ? 'vigente' : 'anulado',
            ];
        })->all();
    }

    /**
     * @param  list<string>  $statuses
     * @return list<array<string, Money|string>>
     */
    public function expenseRows(?string $from, ?string $to, array $statuses): array
    {
        $query = Expense::query()->orderBy('expense_date')->orderBy('id');

        if ($from !== null) {
            $query->whereDate('expense_date', '>=', $from);
        }

        if ($to !== null) {
            $query->whereDate('expense_date', '<=', $to);
        }

        if (! in_array('anulado', $statuses, true)) {
            $query->whereNull('voided_at');
        } elseif (! in_array('vigente', $statuses, true)) {
            $query->whereNotNull('voided_at');
        }

        return $query->get()->map(fn (Expense $expense): array => [
            'fecha' => $expense->expense_date->format('d/m/Y'),
            'rubro' => $expense->category->label(),
            'descripcion' => $expense->description,
            'proveedor' => $expense->supplier_name ?? '',
            'comprobante' => $expense->document_number ?? '',
            'importe' => $expense->amount,
            'metodo' => $expense->method->label(),
            'tipo' => $expense->is_recurring ? 'fijo' : 'variable',
            'estado' => $expense->voided_at === null ? 'vigente' : 'anulado',
        ])->all();
    }

    /**
     * Total vigente de un conjunto de filas (los anulados se listan pero no suman).
     *
     * @param  list<array<string, Money|string>>  $rows
     */
    public static function total(array $rows): Money
    {
        return (new Collection($rows))
            ->filter(fn (array $row) => $row['estado'] === 'vigente')
            ->reduce(fn (Money $carry, array $row) => $carry->plus($row['importe']), Money::zero());
    }

    /**
     * @param  list<string>  $statuses
     * @return array{payment_count: int, expense_count: int, total_payments: Money, total_expenses: Money, sample_payments: list<array<string, Money|string>>, sample_expenses: list<array<string, Money|string>>}
     */
    public function preview(?string $from, ?string $to, array $statuses): array
    {
        $payments = $this->paymentRows($from, $to, $statuses);
        $expenses = $this->expenseRows($from, $to, $statuses);

        return [
            'payment_count' => count($payments),
            'expense_count' => count($expenses),
            'total_payments' => self::total($payments),
            'total_expenses' => self::total($expenses),
            'sample_payments' => array_slice($payments, 0, self::SAMPLE_SIZE),
            'sample_expenses' => array_slice($expenses, 0, self::SAMPLE_SIZE),
        ];
    }

    /**
     * Escribe el ZIP en un archivo temporal y devuelve su ruta (quien llama lo borra tras enviarlo).
     *
     * @param  list<string>  $statuses
     */
    public function buildZip(?string $from, ?string $to, array $statuses, string $separator = ','): string
    {
        $path = tempnam(sys_get_temp_dir(), 'contador');

        if ($path === false) {
            throw new RuntimeException('No se pudo preparar el archivo.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo preparar el archivo.');
        }

        $zip->addFromString('cobros.csv', self::toCsv($this->paymentRows($from, $to, $statuses), self::PAYMENT_HEADERS, $separator));
        $zip->addFromString('gastos.csv', self::toCsv($this->expenseRows($from, $to, $statuses), self::EXPENSE_HEADERS, $separator));
        $zip->close();

        return $path;
    }

    public static function filename(?string $from, ?string $to): string
    {
        return 'contador_'.($from ?? 'inicio').'_'.($to ?? 'fin').'.zip';
    }

    /**
     * CSV con BOM UTF-8 para que Excel muestre tildes y ñ.
     *
     * @param  list<array<string, Money|string>>  $rows
     * @param  list<string>  $headers
     */
    public static function toCsv(array $rows, array $headers, string $separator = ','): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('No se pudo preparar el archivo.');
        }

        fputcsv($handle, $headers, $separator, '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $h) => self::cell($row[$h] ?? '', $separator), $headers), $separator, '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return "\xEF\xBB\xBF".$csv;
    }

    private static function cell(Money|string $value, string $separator): string
    {
        // Importe: siempre número (un negativo es legítimo y no debe tratarse como fórmula).
        if ($value instanceof Money) {
            $text = (string) $value;

            return $separator === ';' ? str_replace('.', ',', $text) : $text;
        }

        // Texto libre (nombres, descripciones): evita que Excel lo ejecute como fórmula.
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
