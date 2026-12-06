<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\App\ShipmentItineraryController;
use Illuminate\Support\Facades\Route;
use Logistics\Shipments\Presentation\Http\Controller\BusinessAccountBalanceController;
use Logistics\Shipments\Presentation\Http\Controller\ChangeServiceLevelController;
use Logistics\Shipments\Presentation\Http\Controller\DailyKpisController;
use Logistics\Shipments\Presentation\Http\Controller\GeocodeShipmentAddressController;
use Logistics\Shipments\Presentation\Http\Controller\ImportShipmentsController;
use Logistics\Shipments\Presentation\Http\Controller\ListLowConfidenceAddressesController;
use Logistics\Shipments\Presentation\Http\Controller\ListShipmentsController;
use Logistics\Shipments\Presentation\Http\Controller\LookupOrdersController;
use Logistics\Shipments\Presentation\Http\Controller\ReceiveShipmentController;
use Logistics\Shipments\Presentation\Http\Controller\RecordCustomerPickupController;
use Logistics\Shipments\Presentation\Http\Controller\RescheduleShipmentsController;
use Logistics\Shipments\Presentation\Http\Controller\SetCodController;
use Logistics\Shipments\Presentation\Http\Controller\ShipmentBalanceController;
use Logistics\Shipments\Presentation\Http\Controller\ShipmentSummaryController;
use Logistics\Shipments\Presentation\Http\Controller\ShowShipmentController;

/*
| Fragmento de rutas del contexto shipments (recepción de pedidos).
|
| Devuelve un mapa puerta => closure; el integrador invoca cada closure dentro del grupo de su puerta
| (prefijo + middleware los pone routes/api.php). Rutas relativas a la puerta. Los controllers invocan
| Application vía CommandBus/QueryBus del contenedor.
*/

return [
    // Puerta integrations — SAP / Magento / webhooks: ingreso único e idempotente de pedidos.
    'integrations' => static function (): void {
        Route::name('shipments.')->group(function (): void {
            Route::post('shipments', ReceiveShipmentController::class)->name('receive');
            // Carga masiva desde planilla CSV/Excel (SHP-06): ingreso fila por fila, idempotente.
            Route::post('shipments/import', ImportShipmentsController::class)->name('import');
        });
    },

    // Puerta app — ver pedidos, resumen del tablero, KPIs del día, revisar direcciones de baja confianza y
    // re-geocodificar.
    'app' => static function (): void {
        Route::name('shipments.')->group(function (): void {
            Route::get('shipments', ListShipmentsController::class)->name('index');
            // Resumen agregado del tablero (antes de {shipment} para que "summary" no se tome como id).
            Route::get('shipments/summary', ShipmentSummaryController::class)->name('summary');
            Route::get('shipments/low-confidence-addresses', ListLowConfidenceAddressesController::class)
                ->name('low-confidence-addresses');
            // Reprogramación (uno, varios, por camión o por ciudad). Antes de {shipment} para que no se tome
            // como id. Pedidos puntuales (`shipment_ids`): los aplica el admin y el planificador, este último
            // solo dentro de su ciudad (403 `out_of_scope_city`); el supervisor solo ve la vista previa.
            // Masivo (por camión o por ciudad): APLICAR es solo de admin y la vista previa, de admin y
            // supervisor; el planificador recibe 403 `insufficient_role` (lo decide el controller).
            Route::post('shipments/reschedule/preview', [RescheduleShipmentsController::class, 'preview'])
                ->middleware('role:supervisor,planificador,admin,chofer')
                ->name('reschedule.preview');
            Route::post('shipments/reschedule', [RescheduleShipmentsController::class, 'apply'])
                ->middleware('role:planificador,admin,chofer')
                ->name('reschedule.apply');
            // Saldo «x de n» (backorder, OLA 4.5) de un pedido: entregado vs pendiente por SKU/bulto. Antes de
            // {shipment} para que "balance" no se tome como id; el alcance por rol lo resuelve el controller.
            Route::get('shipments/{shipment}/balance', ShipmentBalanceController::class)->name('balance');
            // Itinerario multi-tramo del envío con puntos de control (OLA VII). Antes de {shipment} para que
            // "legs" no se tome como id; el alcance por rol lo resuelve el propio controller.
            Route::get('shipments/{shipment}/legs', ShipmentItineraryController::class)->name('legs');
            Route::get('shipments/{shipment}', ShowShipmentController::class)->name('show');
            Route::post('shipments/{shipment}/geocode', GeocodeShipmentAddressController::class)
                ->middleware('order.scope')
                ->name('geocode');
            // Cierre por «el cliente manda su camión» (OLA 4.2): escritura de operación → alcance por rol
            // (`order.scope`) y roles de carga/oficina.
            Route::post('shipments/{shipment}/customer-pickup', RecordCustomerPickupController::class)
                ->middleware(['order.scope', 'role:tienda,supervisor,admin,planificador'])
                ->name('customer-pickup');
            // OLA IV (F5/F6): monto a cobrar en destino (COD) y nivel de servicio del envío. Escritura de
            // oficina con alcance por rol.
            Route::put('shipments/{shipment}/cod', SetCodController::class)
                ->middleware(['order.scope', 'role:supervisor,admin,planificador'])
                ->name('cod');
            Route::put('shipments/{shipment}/service-level', ChangeServiceLevelController::class)
                ->middleware(['order.scope', 'role:supervisor,admin,planificador'])
                ->name('service-level');

            // Saldo «x de n» por CUENTA B2B (OLA 4.5): consolidado de los envíos de la cuenta. Solo oficina.
            Route::get('business-accounts/{account}/balance', BusinessAccountBalanceController::class)
                ->middleware('role:supervisor,admin,planificador')
                ->name('business-accounts.balance');
        });

        // Consulta ABIERTA de pedidos por código o etiqueta: solo lectura, cualquier rol autenticado de la
        // app y SIN alcance por rol (a propósito no lleva middleware `role:`).
        Route::get('orders/lookup', LookupOrdersController::class)->name('orders.lookup');

        // Las escrituras de operación de un pedido o un envío (acá, en etiquetas y en ejecución) llevan el
        // middleware `order.scope`: 403 con `code` propio si no es del alcance del usuario (su ciudad, su
        // tienda o su asignación). Las lecturas de consulta de arriba quedan abiertas a propósito.

        // KPIs operativos del día (chofer / supervisor / tienda), alcance por rol server-side.
        Route::get('kpis/daily', DailyKpisController::class)->name('kpis.daily');
    },
];
