<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Contract;

use Illuminate\Http\UploadedFile;
use Logistics\Service\Application\ReadModel\StoredServicePhoto;
use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Puerta de almacenamiento de fotos de evidencia de una orden de servicio técnico (OLA 5.1).
 *
 * El técnico resuelve la visita con `photo_urls` (URLs ya subidas), pero una orden de servicio puede no
 * tener envío, así que el uploader de prueba de entrega (que exige `shipment_id`) no sirve. Esta puerta
 * sube la foto de la cámara a un disco y devuelve su referencia durable; esa URL es la que luego viaja en
 * `resolve.photo_urls`. La Presentation sube a través de este contrato de Application: nunca toca el
 * almacenamiento (Infrastructure) directo, y el contexto no depende de ningún otro (autonomía por ADR 001).
 *
 * La subida NO es un hecho de dominio (no toca el agregado): es un adjunto. Por eso es una puerta de
 * Application, no un comando.
 */
interface ServicePhotoStorage
{
    /**
     * Persiste la foto de la orden de servicio y devuelve su referencia (disco + path + URL).
     *
     * Con `$idempotencyKey` (la clave del reintento offline de la app) la subida es IDEMPOTENTE: la misma
     * clave para la misma orden siempre resuelve a la MISMA referencia; si la foto ya se guardó, se devuelve
     * la referencia original sin reescribirla (nunca se duplica la foto).
     *
     * @throws ServiceException si no se pudo guardar tras los reintentos.
     */
    public function store(string $serviceOrderId, UploadedFile $file, ?string $idempotencyKey = null): StoredServicePhoto;
}
