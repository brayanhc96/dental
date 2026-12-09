<?php

namespace App\Reports;

use App\Enums\QuoteStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\User;

/**
 * Reporte de presupuestos (familia `reports.budgets.read` de DentalPin): presupuestos CREADOS en el
 * rango (`created_at`), solo la última versión de cada uno (las reemplazadas no cuentan).
 * Tasa de aceptación = aprobados / (aprobados + rechazados).
 * Diferencias: no existe el estado «completado» de presupuesto (el avance está en planes de
 * tratamiento); «en curso» = borrador + enviado.
 */
final class BudgetReport
{
    /**
     * @return array{summary: array{total_created: int, total_amount: string, accepted_count: int, accepted_amount: string, rejected_count: int, pending_count: int, acceptance_rate: float, average_value: string}, by_status: list<array{status: string, label: string, count: int, total: string}>, by_professional: list<array{name: string, count: int, total: string, accepted_count: int, acceptance_rate: float}>, by_treatment: list<array{name: string, occurrences: int, quantity: int, total: string}>}
     */
    public function run(ReportRange $range, int $topTreatments = 10): array
    {
        // Solo la versión vigente de cada presupuesto: una v1 rechazada/caducada que dio lugar a una v2
        // no debe contar dos veces (inflaría montos y bajaría la tasa de aceptación).
        $base = fn () => Quote::query()
            ->where('created_at', '>=', $range->start)->where('created_at', '<', $range->end)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('quotes as child')->whereColumn('child.parent_quote_id', 'quotes.id'));

        $accepted = QuoteStatus::Accepted->value;
        $rejected = QuoteStatus::Rejected->value;
        $pending = [QuoteStatus::Draft->value, QuoteStatus::Sent->value];

        $t = $base()->selectRaw(
            'COUNT(*) as n, COALESCE(SUM(total), 0) as amount,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as acc_n,
             COALESCE(SUM(CASE WHEN status = ? THEN total ELSE 0 END), 0) as acc_amount,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as rej_n,
             COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) as pend_n,
             COALESCE(ROUND(SUM(total) / NULLIF(COUNT(*), 0), 2), 0) as average',
            [$accepted, $accepted, $rejected, $pending[0], $pending[1]],
        )->toBase()->first();

        $acc = (int) $t->acc_n;
        $rej = (int) $t->rej_n;

        $byStatus = [];
        $rows = $base()->selectRaw('status, COUNT(*) as n, SUM(total) as amount')->groupBy('status')->toBase()->get()->keyBy('status');
        foreach (QuoteStatus::cases() as $status) {
            $row = $rows->get($status->value);
            if ($row === null) {
                continue;
            }
            $byStatus[] = [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => (int) $row->n,
                'total' => BillingReport::money($row->amount),
            ];
        }

        $byProfessional = [];
        $rows = $base()->selectRaw(
            'created_by, COUNT(*) as n, SUM(total) as amount, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as acc_n,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rej_n',
            [$accepted, $rejected],
        )->groupBy('created_by')->orderByDesc('amount')->toBase()->get();
        $names = User::withTrashed()->whereIn('id', $rows->pluck('created_by')->filter()->all())->pluck('name', 'id');
        foreach ($rows as $row) {
            $byProfessional[] = [
                'name' => $row->created_by ? (string) ($names[$row->created_by] ?? 'Usuario eliminado') : 'Sin asignar',
                'count' => (int) $row->n,
                'total' => BillingReport::money($row->amount),
                'accepted_count' => (int) $row->acc_n,
                'acceptance_rate' => ReportRange::rate((int) $row->acc_n, (int) $row->acc_n + (int) $row->rej_n),
            ];
        }

        $byTreatment = [];
        $rows = QuoteItem::query()
            ->whereIn('quote_id', $base()->select('id'))
            ->selectRaw('service_id, COUNT(*) as n, COALESCE(SUM(quantity), 0) as qty, COALESCE(SUM(line_total), 0) as amount')
            ->groupBy('service_id')->orderByDesc('n')->orderByDesc('amount')->limit($topTreatments)->toBase()->get();
        $services = Service::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('service_id')->filter()->all())->pluck('name', 'id');
        foreach ($rows as $row) {
            $byTreatment[] = [
                'name' => (string) ($services[$row->service_id] ?? 'Tratamiento eliminado'),
                'occurrences' => (int) $row->n,
                'quantity' => (int) $row->qty,
                'total' => BillingReport::money($row->amount),
            ];
        }

        return [
            'summary' => [
                'total_created' => (int) $t->n,
                'total_amount' => BillingReport::money($t->amount),
                'accepted_count' => $acc,
                'accepted_amount' => BillingReport::money($t->acc_amount),
                'rejected_count' => $rej,
                'pending_count' => (int) $t->pend_n,
                'acceptance_rate' => ReportRange::rate($acc, $acc + $rej),
                'average_value' => BillingReport::money($t->average),
            ],
            'by_status' => $byStatus,
            'by_professional' => $byProfessional,
            'by_treatment' => $byTreatment,
        ];
    }

    /**
     * Situación actual de los planes de tratamiento (familia `reports.operational.read`, «plan pipeline»).
     *
     * @return list<array{status: string, label: string, count: int}>
     */
    public function planPipeline(): array
    {
        $rows = TreatmentPlan::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->toBase()->get()->keyBy('status');
        $out = [];
        foreach (TreatmentPlanStatus::cases() as $status) {
            $out[] = ['status' => $status->value, 'label' => $status->label(), 'count' => (int) ($rows->get($status->value)->n ?? 0)];
        }

        return $out;
    }
}
