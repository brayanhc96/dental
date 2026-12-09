<?php

use App\Http\Controllers\PurchaseOrderPdfController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Órdenes de compra (réplica DentalPin `purchase_orders`) y sugerencias de reposición (`inventory_reorder`).
Volt::route('compras/pedidos', 'pages.purchase-orders.index')
    ->middleware(['auth', 'can:purchase_orders.view'])
    ->name('purchase-orders.index');

Route::get('compras/pedidos/{purchaseOrder}/pdf', PurchaseOrderPdfController::class)
    ->middleware(['auth', 'can:purchase_orders.view'])
    ->name('purchase-orders.pdf');

Volt::route('compras/reposicion', 'pages.purchase-orders.reorder')
    ->middleware(['auth', 'can:inventory_reorder.view'])
    ->name('purchase-orders.reorder');
