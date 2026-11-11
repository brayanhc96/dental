<?php

namespace App\Http\Controllers;

use App\Reports\MonthlySummary;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Exporta el tablero de reportes (mismo cálculo que la pantalla). */
class ReportExportController extends Controller
{
    public function csv(Request $request, MonthlySummary $summary): StreamedResponse
    {
        $data = $this->load($request, $summary);
        $name = $this->basename($data).'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            $this->writeRows($out, $data);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function excel(Request $request, MonthlySummary $summary): StreamedResponse
    {
        $data = $this->load($request, $summary);
        $name = $this->basename($data).'.xls';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fwrite($out, "sep=,\n");
            $this->writeRows($out, $data);
            fclose($out);
        }, $name, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(Request $request, MonthlySummary $summary): array
    {
        $validated = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'profesional' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $user = $request->user();
        abort_unless($user, 403);

        $dentistId = isset($validated['profesional']) ? (int) $validated['profesional'] : null;
        if ($dentistId && ! $user->can('reports.view_all') && ! $user->can('appointments.view_all')) {
            $dentistId = $user->id;
        }

        $withIncome = $user->can('payments.view');
        $withDebt = $user->can('reports.view_all') && $withIncome;

        return $summary->run(
            $validated['desde'],
            $validated['hasta'],
            $withIncome,
            $withDebt,
            $dentistId,
            $user,
        );
    }

    /** @param  array<string, mixed>  $data */
    private function basename(array $data): string
    {
        $suffix = $data['dentist_id'] ? '-pro-'.$data['dentist_id'] : '';

        return 'reporte-'.$data['from'].'-a-'.$data['to'].$suffix;
    }

    /** @param  resource  $out */
    private function writeRows($out, array $data): void
    {
        fputcsv($out, ['seccion', 'concepto', 'valor']);

        if ($data['income'] !== null) {
            fputcsv($out, ['ingresos', 'total_vigente', $data['income']['total']]);
            fputcsv($out, ['ingresos', 'cobros_vigentes', $data['income']['count']]);
            foreach ($data['income']['by_method'] as $row) {
                fputcsv($out, ['ingresos_metodo', $row['label'], $row['total']]);
            }
        }

        if ($data['debt'] !== null) {
            fputcsv($out, ['deuda', 'pendiente_total', $data['debt']['total']]);
            fputcsv($out, ['deuda', 'pacientes_con_saldo', $data['debt']['patients']]);
        }

        fputcsv($out, ['agenda', 'citas_total', $data['agenda']['total']]);
        fputcsv($out, ['agenda', 'asistencias', $data['agenda']['attended']]);
        fputcsv($out, ['agenda', 'inasistencias', $data['agenda']['no_show']]);
        fputcsv($out, ['agenda', 'cancelaciones', $data['agenda']['cancelled']]);
        if ($data['agenda']['occupancy_pct'] !== null) {
            fputcsv($out, ['agenda', 'ocupacion_pct', $data['agenda']['occupancy_pct']]);
        }

        foreach ($data['appointments'] as $row) {
            fputcsv($out, ['citas_estado', $row['status'], $row['count']]);
        }

        fputcsv($out, ['presupuestos', 'emitidos', $data['quotes']['sent']]);
        fputcsv($out, ['presupuestos', 'aceptados', $data['quotes']['accepted']]);
        if ($data['quotes']['conversion_pct'] !== null) {
            fputcsv($out, ['presupuestos', 'conversion_pct', $data['quotes']['conversion_pct']]);
        }

        foreach ($data['treatments']['by_service'] as $row) {
            fputcsv($out, ['tratamientos_servicio', $row['label'], $row['count']]);
        }
        foreach ($data['treatments']['by_dentist'] as $row) {
            fputcsv($out, ['tratamientos_profesional', $row['label'], $row['count']]);
        }

        fputcsv($out, ['pacientes', 'nuevos', $data['patients']['new']]);
        fputcsv($out, ['pacientes', 'recurrentes', $data['patients']['returning']]);
        fputcsv($out, ['recalls', 'contactados', $data['recalls']['contacted']]);
        fputcsv($out, ['recalls', 'agendados', $data['recalls']['scheduled']]);
    }
}
