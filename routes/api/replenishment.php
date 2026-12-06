<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Replenishment\Presentation\Http\Controller\ApproveSupplyOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\CancelCollectionOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\CancelSupplyOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\CreateCollectionOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\CreateSupplyOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\DispatchCollectionOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\GetCollectionOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\GetSupplyOrderController;
use Logistics\Replenishment\Presentation\Http\Controller\ListCollectionOrdersController;
use Logistics\Replenishment\Presentation\Http\Controller\ListSupplyOrdersController;
use Logistics\Replenishment\Presentation\Http\Controller\MarkCollectionOrderCompletedController;
use Logistics\Replenishment\Presentation\Http\Controller\MarkSupplyOrderInTransitController;
use Logistics\Replenishment\Presentation\Http\Controller\MarkSupplyOrderReceivedController;
use Logistics\Replenishment\Presentation\Http\Controller\SetPickupsController;
use Logistics\Replenishment\Presentation\Http\Controller\SetSupplyLinesController;

/*
 * Rutas del contexto Replenishment (reposición/abastecimiento + recojo multi-origen). Van en la puerta
 * `integrations` (credenciales de servicio): la reposición y los recojos los gestiona un sistema integrado
 * / backoffice, no la app de campo ni los canales de clientes. Contrato en openapi/v1.yaml
 * (OLA IV / F7 del roadmap de plataforma logística integral).
 */
return [
    'integrations' => static function (): void {
        Route::prefix('replenishment')->name('replenishment.')->group(function (): void {
            // Órdenes de abastecimiento/reposición (SupplyOrder).
            Route::post('supply-orders', CreateSupplyOrderController::class)->name('supply-orders.create');
            Route::get('supply-orders', ListSupplyOrdersController::class)->name('supply-orders.index');
            Route::get('supply-orders/{supplyOrderId}', GetSupplyOrderController::class)->name('supply-orders.show');
            Route::put('supply-orders/{supplyOrderId}/lines', SetSupplyLinesController::class)->name('supply-orders.lines.set');
            Route::post('supply-orders/{supplyOrderId}/approve', ApproveSupplyOrderController::class)->name('supply-orders.approve');
            Route::post('supply-orders/{supplyOrderId}/mark-in-transit', MarkSupplyOrderInTransitController::class)->name('supply-orders.mark-in-transit');
            Route::post('supply-orders/{supplyOrderId}/mark-received', MarkSupplyOrderReceivedController::class)->name('supply-orders.mark-received');
            Route::post('supply-orders/{supplyOrderId}/cancel', CancelSupplyOrderController::class)->name('supply-orders.cancel');

            // Órdenes de recojo multi-origen (CollectionOrder).
            Route::post('collection-orders', CreateCollectionOrderController::class)->name('collection-orders.create');
            Route::get('collection-orders', ListCollectionOrdersController::class)->name('collection-orders.index');
            Route::get('collection-orders/{collectionOrderId}', GetCollectionOrderController::class)->name('collection-orders.show');
            Route::put('collection-orders/{collectionOrderId}/pickups', SetPickupsController::class)->name('collection-orders.pickups.set');
            Route::post('collection-orders/{collectionOrderId}/dispatch', DispatchCollectionOrderController::class)->name('collection-orders.dispatch');
            Route::post('collection-orders/{collectionOrderId}/complete', MarkCollectionOrderCompletedController::class)->name('collection-orders.complete');
            Route::post('collection-orders/{collectionOrderId}/cancel', CancelCollectionOrderController::class)->name('collection-orders.cancel');
        });
    },
];
