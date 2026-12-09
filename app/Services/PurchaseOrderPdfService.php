<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\Clinic;
use App\Models\PurchaseOrder;
use App\Support\ClinicClock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * PDF de una orden de compra (como DentalPin): datos del consultorio, proveedor, fecha prevista, líneas con
 * cantidad pedida/recibida, precio e importe, total en S/ y notas. El borrador lleva marca «BORRADOR».
 */
final class PurchaseOrderPdfService
{
    public function download(PurchaseOrder $order): Response
    {
        return Pdf::loadView('pdf.purchase-order', $this->viewData($order))
            ->setPaper('a4')
            ->download(PurchaseOrderService::number($order).'.pdf');
    }

    public function html(PurchaseOrder $order): string
    {
        return view('pdf.purchase-order', $this->viewData($order))->render();
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(PurchaseOrder $order): array
    {
        $order->loadMissing(['supplier', 'lines.item']);
        $clinic = Clinic::query()->find($order->clinic_id);

        return [
            'order' => $order,
            'number' => PurchaseOrderService::number($order),
            'clinicName' => $clinic?->trade_name ?: 'Consultorio',
            'clinicRuc' => $clinic?->ruc,
            'clinicAddress' => $clinic?->fiscal_address,
            'created' => PurchaseOrderService::createdLocal($order),
            'expected' => $order->expected_date?->format('d/m/Y') ?? '—',
            'isDraft' => $order->status === PurchaseOrderStatus::Draft,
            'total' => $order->total(),
            'generatedAt' => ClinicClock::now()->format('d/m/Y H:i'),
        ];
    }
}
