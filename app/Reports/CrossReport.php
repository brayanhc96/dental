<?php

namespace App\Reports;

/**
 * Arma los datos de cada pestaña del reporte cruzado y sus filas CSV.
 * Una sola fuente para la pantalla (`pages.reports.index`) y la descarga (`ReportExportController`).
 */
final class CrossReport
{
    public function __construct(
        private readonly BillingReport $billing,
        private readonly BudgetReport $budgets,
        private readonly SchedulingReport $scheduling,
        private readonly PatientReport $patients,
        private readonly ExpenseReport $expenses,
    ) {}

    /** @return array<string, mixed> */
    public function build(string $section, ReportRange $range, ?int $dentistId = null, ?int $roomId = null, bool $withOperational = false, bool $forExport = false): array
    {
        return match ($section) {
            'cobros' => $this->billing->collections($range),
            // Pantalla: 200 filas de detalle; CSV: todas, para que el detalle cuadre con el total.
            'por-cobrar' => $this->billing->receivables($forExport ? PHP_INT_MAX : 200),
            'presupuestos' => $this->budgets->run($range) + ['pipeline' => $withOperational ? $this->budgets->planPipeline() : null],
            'agenda' => $this->scheduling->filter($dentistId, $roomId)->run($range),
            'pacientes' => ['demographics' => $this->patients->demographics(), 'visits' => $this->patients->visits($range)],
            'gastos' => $this->expenses->run($range),
            default => throw new \InvalidArgumentException("Sección desconocida: {$section}"),
        };
    }

    /**
     * Filas CSV: bloque, concepto, cantidad, monto (vacío cuando no aplica).
     *
     * @param  array<string, mixed>  $data
     * @return list<list<string|int|float|null>>
     */
    public function csvRows(string $section, array $data): array
    {
        $rows = [['bloque', 'concepto', 'cantidad', 'monto']];

        switch ($section) {
            case 'cobros':
                $s = $data['summary'];
                $rows[] = ['resumen', 'Cobros vigentes', $s['count'], $s['total']];
                $rows[] = ['resumen', 'Ticket promedio', null, $s['average']];
                $rows[] = ['resumen', 'Cobros anulados', $s['voided_count'], $s['voided_total']];
                foreach ($data['by_method'] as $r) {
                    $rows[] = ['por_metodo', $r['label'], $r['count'], $r['total']];
                }
                foreach ($data['by_month'] as $r) {
                    $rows[] = ['por_mes', $r['month'], $r['count'], $r['total']];
                }
                break;

            case 'por-cobrar':
                $rows[] = ['resumen', 'Saldo por cobrar', $data['count'], $data['total']];
                foreach ($data['buckets'] as $b) {
                    $rows[] = ['antiguedad', $b['label'].' días', $b['count'], $b['total']];
                }
                foreach ($data['rows'] as $r) {
                    $rows[] = ['detalle', $r['number'].' · '.$r['patient'].' · '.$r['days'].' días', 1, $r['balance']];
                }
                break;

            case 'presupuestos':
                $s = $data['summary'];
                $rows[] = ['resumen', 'Creados', $s['total_created'], $s['total_amount']];
                $rows[] = ['resumen', 'Aprobados', $s['accepted_count'], $s['accepted_amount']];
                $rows[] = ['resumen', 'Rechazados', $s['rejected_count'], null];
                $rows[] = ['resumen', 'En curso', $s['pending_count'], null];
                $rows[] = ['resumen', 'Tasa de aceptación (%)', $s['acceptance_rate'], null];
                $rows[] = ['resumen', 'Valor promedio', null, $s['average_value']];
                foreach ($data['by_status'] as $r) {
                    $rows[] = ['por_estado', $r['label'], $r['count'], $r['total']];
                }
                foreach ($data['by_professional'] as $r) {
                    $rows[] = ['por_profesional', $r['name'], $r['count'], $r['total']];
                }
                foreach ($data['by_treatment'] as $r) {
                    $rows[] = ['por_tratamiento', $r['name'], $r['occurrences'], $r['total']];
                }
                foreach ($data['pipeline'] ?? [] as $r) {
                    $rows[] = ['planes', $r['label'], $r['count'], null];
                }
                break;

            case 'agenda':
                $s = $data['summary'];
                $rows[] = ['resumen', 'Citas', $s['total'], null];
                foreach ($s['counts'] as $r) {
                    $rows[] = ['por_estado', $r['label'], $r['count'], null];
                }
                $rows[] = ['tasas', 'Atendidas (%)', $s['completion_rate'], null];
                $rows[] = ['tasas', 'Canceladas (%)', $s['cancellation_rate'], null];
                $rows[] = ['tasas', 'No asistió (%)', $s['no_show_rate'], null];
                $rows[] = ['primeras_visitas', 'Primera cita en la clínica', $data['first_visits']['new_patients'], null];
                foreach ($data['by_professional'] as $r) {
                    $rows[] = ['por_profesional', $r['name'].' (horas atendidas: '.$r['hours'].')', $r['count'], null];
                }
                foreach ($data['by_room'] as $r) {
                    $rows[] = ['por_consultorio', $r['name'].' (horas: '.$r['hours'].')', $r['count'], null];
                }
                foreach ($data['by_day'] as $r) {
                    $rows[] = ['por_dia', $r['day'], $r['count'], null];
                }
                break;

            case 'pacientes':
                $d = $data['demographics'];
                $v = $data['visits'];
                $rows[] = ['resumen', 'Pacientes (sin archivados)', $d['total'], null];
                foreach ($d['age_bands'] as $r) {
                    $rows[] = ['edad', $r['band'], $r['count'], null];
                }
                foreach ($d['sexes'] as $r) {
                    $rows[] = ['sexo', $r['label'], $r['count'], null];
                }
                foreach ($d['areas'] as $r) {
                    $rows[] = ['distrito', $r['area'], $r['count'], null];
                }
                $rows[] = ['visitas', 'Pacientes nuevos', $v['new_patients'], null];
                $rows[] = ['visitas', 'Pacientes recurrentes', $v['returning_patients'], null];
                $rows[] = ['visitas', 'Visitas', $v['total_visits'], null];
                $rows[] = ['visitas', 'Visitas por paciente', $v['visits_per_patient'], null];
                $rows[] = ['visitas', 'Fichas registradas', $v['registered'], null];
                break;

            case 'gastos':
                $rows[] = ['resumen', 'Gastos vigentes', $data['count'], $data['total']];
                foreach ($data['by_category'] as $r) {
                    $rows[] = ['por_rubro', $r['label'], $r['count'], $r['total']];
                }
                break;
        }

        return $rows;
    }
}
