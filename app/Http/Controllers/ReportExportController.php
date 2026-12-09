<?php

namespace App\Http\Controllers;

use App\Reports\CrossReport;
use App\Reports\MonthlySummary;
use App\Reports\ReportRange;
use App\Reports\ReportSections;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Exporta el resumen de reportes en CSV (mismo cálculo que la pantalla). */
class ReportExportController extends Controller
{
    public function csv(Request $request, MonthlySummary $summary): StreamedResponse
    {
        $validated = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        // Módulo reports (2026-12-04): `seccion` opcional exporta una pestaña del reporte cruzado.
        // Sin `seccion` la salida es la de siempre.
        if ($request->filled('seccion')) {
            return $this->sectionCsv($request, $validated['desde'], $validated['hasta']);
        }

        $withIncome = $request->user()->can('payments.view');
        $data = $summary->run($validated['desde'], $validated['hasta'], $withIncome);

        $name = 'reporte-'.$validated['desde'].'-a-'.$validated['hasta'].'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['seccion', 'concepto', 'valor']);

            if ($data['income'] !== null) {
                fputcsv($out, ['ingresos', 'total_vigente', $data['income']['total']]);
                fputcsv($out, ['ingresos', 'cobros_vigentes', $data['income']['count']]);
            }

            foreach ($data['appointments'] as $row) {
                fputcsv($out, ['citas', $row['status'], $row['count']]);
            }

            fputcsv($out, ['presupuestos', 'enviados', $data['quotes']['sent']]);
            fputcsv($out, ['presupuestos', 'aceptados', $data['quotes']['accepted']]);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function sectionCsv(Request $request, string $from, string $to): StreamedResponse
    {
        $extra = $request->validate([
            'seccion' => ['required', 'string', Rule::in(array_keys(ReportSections::SECTIONS))],
            'odontologo' => ['nullable', 'integer', 'min:1'],
            'consultorio' => ['nullable', 'integer', 'min:1'],
        ]);
        $section = $extra['seccion'];

        abort_if($section === ReportSections::SUMMARY, 404);
        abort_unless(ReportSections::allows($request->user(), $section), 403);

        $report = app(CrossReport::class);
        $data = $report->build(
            $section,
            ReportRange::make($from, $to),
            isset($extra['odontologo']) ? (int) $extra['odontologo'] : null,
            isset($extra['consultorio']) ? (int) $extra['consultorio'] : null,
            $request->user()->can('reports.operational.read'),
            forExport: true,
        );
        $rows = $report->csvRows($section, $data);

        $name = 'reporte-'.$section.'-'.$from.'-a-'.$to.'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel abre bien tildes y ñ.
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safeCell(...), $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita fórmulas al abrir en Excel (nombres que empiezan con = + - @). */
    private static function safeCell(string|int|float|null $value): string|int|float|null
    {
        if (is_string($value) && $value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
