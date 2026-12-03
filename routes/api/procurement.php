<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Procurement\Presentation\Http\Controller\ActivateSupplierController;
use Logistics\Procurement\Presentation\Http\Controller\ApprovePurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\CancelPurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\ClosePurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\CreatePurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\GetPurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\GetSupplierController;
use Logistics\Procurement\Presentation\Http\Controller\ListPurchaseOrdersController;
use Logistics\Procurement\Presentation\Http\Controller\ListSuppliersController;
use Logistics\Procurement\Presentation\Http\Controller\ReceivePurchaseOrderController;
use Logistics\Procurement\Presentation\Http\Controller\RegisterSupplierController;
use Logistics\Procurement\Presentation\Http\Controller\SetPurchaseOrderLinesController;
use Logistics\Procurement\Presentation\Http\Controller\SuspendSupplierController;
use Logistics\Procurement\Presentation\Http\Controller\UpdateSupplierController;

/*
 * Rutas del contexto Procurement (compras). Todo en la puerta `integrations` (credenciales de servicio):
 * las compras a proveedores las gestiona un sistema integrado / backoffice, no la app de campo ni los
 * canales de clientes. Contrato en openapi/v1.yaml (OLA II / F1 del roadmap de plataforma integral).
 */
return [
    'integrations' => static function (): void {
        Route::prefix('procurement')->name('procurement.')->group(function (): void {
            // Proveedores.
            Route::post('suppliers', RegisterSupplierController::class)->name('suppliers.register');
            Route::get('suppliers', ListSuppliersController::class)->name('suppliers.index');
            Route::get('suppliers/{supplierId}', GetSupplierController::class)->name('suppliers.show');
            Route::put('suppliers/{supplierId}', UpdateSupplierController::class)->name('suppliers.update');
            Route::post('suppliers/{supplierId}/suspend', SuspendSupplierController::class)->name('suppliers.suspend');
            Route::post('suppliers/{supplierId}/activate', ActivateSupplierController::class)->name('suppliers.activate');

            // Órdenes de compra.
            Route::post('purchase-orders', CreatePurchaseOrderController::class)->name('purchase-orders.create');
            Route::get('purchase-orders', ListPurchaseOrdersController::class)->name('purchase-orders.index');
            Route::get('purchase-orders/{purchaseOrderId}', GetPurchaseOrderController::class)->name('purchase-orders.show');
            Route::put('purchase-orders/{purchaseOrderId}/lines', SetPurchaseOrderLinesController::class)->name('purchase-orders.lines.set');
            Route::post('purchase-orders/{purchaseOrderId}/approve', ApprovePurchaseOrderController::class)->name('purchase-orders.approve');
            Route::post('purchase-orders/{purchaseOrderId}/receive', ReceivePurchaseOrderController::class)->name('purchase-orders.receive');
            Route::post('purchase-orders/{purchaseOrderId}/close', ClosePurchaseOrderController::class)->name('purchase-orders.close');
            Route::post('purchase-orders/{purchaseOrderId}/cancel', CancelPurchaseOrderController::class)->name('purchase-orders.cancel');
        });
    },
];
