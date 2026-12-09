<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderPdfService;
use Illuminate\Http\Response;

/**
 * Descarga el PDF de una orden de compra. La ruta exige `purchase_orders.view`; el scope de clínica hace
 * que una orden de otro consultorio dé 404.
 */
class PurchaseOrderPdfController extends Controller
{
    public function __invoke(PurchaseOrder $purchaseOrder, PurchaseOrderPdfService $pdf): Response
    {
        return $pdf->download($purchaseOrder);
    }
}
