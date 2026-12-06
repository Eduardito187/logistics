<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\App\WarehouseLocationsController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del WMS (warehouse) para la app. Devuelve un mapa puerta => closure; el integrador
| (routes/api.php) lo invoca dentro del grupo de la puerta app (prefijo /app + middleware appBearer).
*/

return [
    'app' => static function (): void {
        // "Dónde está" un SKU (OLA VI, F11.2): ubicaciones + ruta legible + coordenadas del bin.
        Route::get('warehouse/locations', WarehouseLocationsController::class)->name('warehouse.locations');
    },
];
