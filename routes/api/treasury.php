<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Treasury\Presentation\Http\Controller\GetCashSessionController;
use Logistics\Treasury\Presentation\Http\Controller\ListCashSessionsController;
use Logistics\Treasury\Presentation\Http\Controller\ReconcileCashSessionController;

/*
 * Rutas del contexto Treasury (caja/tesorería: COD por jornada). Van en la puerta `integrations`
 * (credenciales de servicio): la conciliación de caja la gestiona el backoffice/oficina, no la app de
 * campo ni los canales de clientes. Contrato en openapi/v1.yaml (OLA IV / F5 del roadmap integral).
 */
return [
    'integrations' => static function (): void {
        Route::prefix('treasury')->name('treasury.')->group(function (): void {
            Route::get('cash-sessions', ListCashSessionsController::class)->name('cash-sessions.index');
            Route::get('cash-sessions/{cashSessionId}', GetCashSessionController::class)->name('cash-sessions.show');
            Route::post('cash-sessions/{cashSessionId}/reconcile', ReconcileCashSessionController::class)->name('cash-sessions.reconcile');
        });
    },
];
