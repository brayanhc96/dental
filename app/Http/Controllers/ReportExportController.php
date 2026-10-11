<?php

namespace App\Http\Controllers;

use App\Reports\MonthlySummary;
use Illuminate\Http\Request;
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
}
