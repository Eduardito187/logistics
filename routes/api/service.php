<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Logistics\Service\Presentation\Http\Controller\GetServiceOrderController;
use Logistics\Service\Presentation\Http\Controller\ListServiceOrdersController;
use Logistics\Service\Presentation\Http\Controller\MarkServiceOnSiteController;
use Logistics\Service\Presentation\Http\Controller\ResolveServiceOrderController;
use Logistics\Service\Presentation\Http\Controller\UploadServiceOrderPhotoController;

/*
 | Fragmento de rutas del contexto Service (servicio técnico amplio, OLA 5.1).
 |
 | Devuelve un mapa puerta => closure; el integrador invoca cada closure dentro del grupo de su puerta.
 | Puerta app (la app interna Flutter): el técnico ve su agenda, marca en sitio y resuelve con evidencia.
 | El alcance por técnico lo deriva el servidor del token (nunca del cuerpo). Agendar/asignar/reprogramar/
 | cancelar es trabajo de oficina y se hace desde el admin Filament (CommandBus).
 |
 | El contrato vive en openapi/v1.yaml: todo endpoint nuevo se agrega ahí en el mismo cambio.
*/
return [
    'app' => static function (): void {
        Route::prefix('service')->name('service.')->group(function (): void {
            // Agenda del técnico (sus propias órdenes) y detalle. Alcance por token.
            Route::get('orders', ListServiceOrdersController::class)->name('orders.index');
            Route::get('orders/{serviceOrderId}', GetServiceOrderController::class)
                ->whereUuid('serviceOrderId')
                ->name('orders.show');

            // Mutaciones de terreno del técnico: marcar en sitio y resolver con evidencia. Gated por rol.
            Route::middleware('role:chofer,supervisor,admin')->group(function (): void {
                Route::post('orders/{serviceOrderId}/on-site', MarkServiceOnSiteController::class)
                    ->whereUuid('serviceOrderId')
                    ->name('orders.on-site');
                Route::post('orders/{serviceOrderId}/resolve', ResolveServiceOrderController::class)
                    ->whereUuid('serviceOrderId')
                    ->name('orders.resolve');
                // Sube una foto de evidencia y devuelve su URL (una orden de servicio puede no tener envío, así
                // que el uploader de prueba de entrega —que exige shipment_id— no sirve). La URL va en resolve.
                // Idempotente por Idempotency-Key en la puerta de almacenamiento (misma clave → misma
                // referencia). Se excluye el middleware genérico `idempotency`: compara el cuerpo crudo y un
                // multipart reintentado trae otro boundary, lo que respondería 409 en vez de la referencia.
                Route::post('orders/{serviceOrderId}/photos', UploadServiceOrderPhotoController::class)
                    ->whereUuid('serviceOrderId')
                    ->withoutMiddleware('idempotency')
                    ->name('orders.photos');
            });
        });
    },
];
