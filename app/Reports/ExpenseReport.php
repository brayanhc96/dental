<?php

namespace App\Reports;

use App\Enums\ExpenseCategory;
use App\Models\Expense;

/**
 * Gastos del período por categoría (sin anulados). `expense_date` ya es fecha de Lima.
 * DentalPin no cruza gastos en `reports`; se añade porque el módulo de gastos existe aquí y el
 * pedido lo incluye («gastos si existen»). Solo lectura.
 */
final class ExpenseReport
{
    /**
     * @return array{total: string, count: int, by_category: list<array{category: string, label: string, total: string, count: int}>}
     */
    public function run(ReportRange $range): array
    {
        $base = fn () => Expense::query()->valid()
            ->where('expense_date', '>=', $range->from)
            ->where('expense_date', '<=', $range->to);

        $t = $base()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->toBase()->first();

        $byCategory = [];
        $rows = $base()->selectRaw('category, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('category')->orderByDesc('total')->toBase()->get();
        foreach ($rows as $row) {
            $byCategory[] = [
                'category' => (string) $row->category,
                'label' => ExpenseCategory::tryFrom((string) $row->category)?->label() ?? (string) $row->category,
                'total' => BillingReport::money($row->total),
                'count' => (int) $row->n,
            ];
        }

        return ['total' => BillingReport::money($t->total ?? 0), 'count' => (int) ($t->n ?? 0), 'by_category' => $byCategory];
    }
}
