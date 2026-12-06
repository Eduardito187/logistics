<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Inventory\Presentation\Http\Controller\GetAvailableToPromiseController;
use Logistics\Inventory\Presentation\Http\Controller\GetLogicalOnHandController;
use Logistics\Inventory\Presentation\Http\Controller\GetLotsForPickingController;
use Logistics\Inventory\Presentation\Http\Controller\GetSkuVelocityController;
use Logistics\Inventory\Presentation\Http\Controller\GetStockOnHandController;
use Logistics\Inventory\Presentation\Http\Controller\ListLotsController;

/*
 * Rutas del contexto Inventory (stock con atribución de dueño). Solo LECTURA, en la puerta `integrations`
 * (lo consume el motor de promesa y el portal del seller). Contrato en openapi/v1.yaml (ADR 017, Fase 3).
 */
return [
    'integrations' => static function (): void {
        Route::prefix('inventory')->name('inventory.')->group(function (): void {
            Route::get('on-hand', GetStockOnHandController::class)->name('on-hand');
            Route::get('available-to-promise', GetAvailableToPromiseController::class)->name('atp');
            Route::get('lots', ListLotsController::class)->name('lots');
            // FEFO (ola I): lotes ordenados para picking (vence primero = sale primero).
            Route::get('lots-for-picking', GetLotsForPickingController::class)->name('lots-for-picking');
            // OLA II: on-hand lógico por almacén (suma de dueños) para la reconciliación físico↔lógico.
            Route::get('logical-on-hand', GetLogicalOnHandController::class)->name('logical-on-hand');
            // F3 (ola I): velocidad de salida por SKU y clasificación ABC derivada del ledger.
            Route::get('velocity', GetSkuVelocityController::class)->name('velocity');
        });
    },
];
