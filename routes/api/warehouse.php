<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\App\WarehouseLocationsController;
use Illuminate\Support\Facades\Route;
use Logistics\Warehouse\Presentation\Http\ConfirmPickController;
use Logistics\Warehouse\Presentation\Http\ExportWarehouseSceneGltfController;
use Logistics\Warehouse\Presentation\Http\GetAutoSlottingPlanController;
use Logistics\Warehouse\Presentation\Http\GetWarehouseAnomaliesController;
use Logistics\Warehouse\Presentation\Http\GetWarehouseLayoutController;
use Logistics\Warehouse\Presentation\Http\GetWarehouseNarrationController;
use Logistics\Warehouse\Presentation\Http\GetWarehouseSceneController;
use Logistics\Warehouse\Presentation\Http\PutAwayScannedStockController;
use Logistics\Warehouse\Presentation\Http\RecordCycleCountController;
use Logistics\Warehouse\Presentation\Http\ReleasePickReservationController;
use Logistics\Warehouse\Presentation\Http\ReservePickController;
use Logistics\Warehouse\Presentation\Http\ResolveBarcodeController;
use Logistics\Warehouse\Presentation\Http\SimulateAisleCongestionController;

/*
| Rutas del WMS (warehouse) para la app. Devuelve un mapa puerta => closure; el integrador
| (routes/api.php) lo invoca dentro del grupo de la puerta app (prefijo /app + middleware appBearer).
|
| API de campo del WMS (Ola 0 P0): put-away, resolución de código de barras, conteo cíclico, picking
| (reservar/confirmar/liberar) y layout del nodo. El actor sale SIEMPRE del token; el alcance por
| ciudad/nodo (W-058) se aplica en el controller. Los POST que crean movimiento se deduplican por la
| cabecera `Idempotency-Key` (middleware `idempotency` de la puerta app).
*/

return [
    'app' => static function (): void {
        // "Dónde está" un SKU (OLA VI, F11.2): ubicaciones + ruta legible + coordenadas del bin.
        Route::get('warehouse/locations', WarehouseLocationsController::class)->name('warehouse.locations');

        // Resolver un código de barras escaneado a su producto (W-055). Consulta abierta (sin alcance).
        Route::get('warehouse/resolve-barcode', ResolveBarcodeController::class)->name('warehouse.resolve-barcode');

        // Layout espacial de un nodo (envolvente + bins), con time-travel opcional `?at=` (W-056).
        Route::get('warehouse/layout', GetWarehouseLayoutController::class)->name('warehouse.layout');

        // Escena del gemelo 3D de un nodo (RT-002): posición/tamaño/color por bin, teselado y streaming por chunk (DX-001/003b).
        Route::get('warehouse/scene', GetWarehouseSceneController::class)->name('warehouse.scene');

        // Export glTF 2.0 del estado actual del gemelo de un nodo (DX-002): intercambio con herramientas 3D externas.
        Route::get('warehouse/scene.gltf', ExportWarehouseSceneGltfController::class)->name('warehouse.scene.gltf');

        // Ubicar (put-away) stock recibido por escaneo del código de fábrica.
        Route::post('warehouse/put-away', PutAwayScannedStockController::class)->name('warehouse.put-away');

        // Conteo cíclico: el actor que contó sale del token (W-044/W-058).
        Route::post('warehouse/cycle-count', RecordCycleCountController::class)->name('warehouse.cycle-count');

        // Picking: reservar, confirmar y liberar una reserva (clave natural ubicación + SKU).
        Route::post('warehouse/picks', ReservePickController::class)->name('warehouse.picks.reserve');
        Route::post('warehouse/picks/confirm', ConfirmPickController::class)->name('warehouse.picks.confirm');
        Route::post('warehouse/picks/release', ReleasePickReservationController::class)->name('warehouse.picks.release');

        // Inteligencia del WMS por REGLA determinista (AI-001..004), sin ML: todas de solo lectura y por nodo
        // (alcance W-058). Alimentan el gemelo 3D / mapa (resaltar bins, colorear pasillos, recorrido narrado).
        Route::get('warehouse/ai/slotting', GetAutoSlottingPlanController::class)->name('warehouse.ai.slotting');
        Route::get('warehouse/ai/anomalies', GetWarehouseAnomaliesController::class)->name('warehouse.ai.anomalies');
        Route::get('warehouse/ai/congestion', SimulateAisleCongestionController::class)->name('warehouse.ai.congestion');
        Route::get('warehouse/ai/narration', GetWarehouseNarrationController::class)->name('warehouse.ai.narration');
    },
];
