<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Customs\Presentation\Http\Controller\AttachCustomsDocumentController;
use Logistics\Customs\Presentation\Http\Controller\CancelBondedEntryController;
use Logistics\Customs\Presentation\Http\Controller\GetBondedEntryController;
use Logistics\Customs\Presentation\Http\Controller\ListBondedEntriesController;
use Logistics\Customs\Presentation\Http\Controller\NationalizeBondedEntryController;
use Logistics\Customs\Presentation\Http\Controller\RegisterBondedEntryController;

/*
 * Rutas del contexto Customs (depósito transitorio aduanero). Todo en la puerta `integrations`
 * (credenciales de servicio): el régimen de importación lo gestiona un sistema integrado / backoffice,
 * no la app de campo ni los canales de clientes. Contrato en openapi/v1.yaml (OLA III / F2 del roadmap
 * de plataforma logística integral).
 */
return [
    'integrations' => static function (): void {
        Route::prefix('customs')->name('customs.')->group(function (): void {
            Route::post('bonded-entries', RegisterBondedEntryController::class)->name('bonded-entries.register');
            Route::get('bonded-entries', ListBondedEntriesController::class)->name('bonded-entries.index');
            Route::get('bonded-entries/{bondedEntryId}', GetBondedEntryController::class)->name('bonded-entries.show');
            Route::post('bonded-entries/{bondedEntryId}/documents', AttachCustomsDocumentController::class)->name('bonded-entries.documents.attach');
            Route::post('bonded-entries/{bondedEntryId}/nationalize', NationalizeBondedEntryController::class)->name('bonded-entries.nationalize');
            Route::post('bonded-entries/{bondedEntryId}/cancel', CancelBondedEntryController::class)->name('bonded-entries.cancel');
        });
    },
];
