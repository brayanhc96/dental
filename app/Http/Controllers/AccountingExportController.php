<?php

namespace App\Http\Controllers;

use App\Reports\ReportRange;
use App\Services\AccountingExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga del ZIP para el contador (cobros.csv + gastos.csv). Permiso accounting_export.export.run. */
class AccountingExportController extends Controller
{
    public function run(Request $request, AccountingExportService $export): BinaryFileResponse
    {
        $validated = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'estado' => ['nullable', 'array'],
            'estado.*' => ['string'],
            'separador' => ['nullable', 'in:coma,puntoycoma'],
        ]);

        $from = $validated['desde'] ?? null;
        $to = $validated['hasta'] ?? null;

        if ($from !== null && $to !== null && ReportRange::error($from, $to) !== null) {
            abort(422, (string) ReportRange::error($from, $to));
        }

        $separator = ($validated['separador'] ?? 'coma') === 'puntoycoma' ? ';' : ',';
        $path = $export->buildZip($from, $to, AccountingExportService::statuses($validated['estado'] ?? null), $separator);

        return response()
            ->download($path, AccountingExportService::filename($from, $to), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
