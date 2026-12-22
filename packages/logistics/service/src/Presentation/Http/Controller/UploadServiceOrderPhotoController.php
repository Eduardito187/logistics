<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Logistics\Service\Application\Contract\ServicePhotoStorage;
use Logistics\Service\Presentation\Http\ApiController;
use Logistics\Service\Presentation\Http\Request\UploadServiceOrderPhotoRequest;
use Throwable;

/**
 * POST /app/service/orders/{serviceOrderId}/photos — sube una foto de evidencia de la orden de servicio y
 * devuelve su referencia (`data.url`), que luego va en `resolve.photo_urls`.
 *
 * Existe porque una orden de servicio puede NO tener envío, y el uploader de prueba de entrega exige
 * `shipment_id`. La subida vive detrás de la puerta ServicePhotoStorage (Application): la Presentation no
 * toca el almacenamiento directo. IDEMPOTENTE por `Idempotency-Key` (header) o `idempotency_key` (campo):
 * la cola offline de la app reintenta y la misma clave devuelve SIEMPRE la referencia original sin duplicar.
 */
final class UploadServiceOrderPhotoController extends ApiController
{
    public function __construct(
        private readonly ServicePhotoStorage $storage,
    ) {}

    public function __invoke(UploadServiceOrderPhotoRequest $request, string $serviceOrderId): JsonResponse
    {
        /** @var UploadedFile $photo */
        $photo = $request->file('photo');

        try {
            $stored = $this->storage->store($serviceOrderId, $photo, $this->idempotencyKey($request));
        } catch (Throwable $exception) {
            // La subida no es un hecho de dominio: un fallo es de infraestructura (500), no una regla violada.
            return $this->error('service_photo_upload_failed', $exception->getMessage(), 500);
        }

        return $this->data($stored->toArray(), 201);
    }

    /**
     * Clave de idempotencia del reintento offline: header `Idempotency-Key` o, de respaldo, el campo
     * `idempotency_key` del formulario. Null si no viene (la subida no se deduplica).
     */
    private function idempotencyKey(UploadServiceOrderPhotoRequest $request): ?string
    {
        foreach ([$request->header('Idempotency-Key'), $request->input('idempotency_key')] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
