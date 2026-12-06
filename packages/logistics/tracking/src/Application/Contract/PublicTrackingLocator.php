<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Contract;

/**
 * Puerto de RESOLUCIÓN del enlace público por referencia de PEDIDO (no por token). Mapea una referencia
 * que el cliente ya conoce —el id externo del pedido, el UUID del pedido o el UUID del envío— al token
 * opaco del seguimiento, para que el iframe embebible no tenga que manejar el token.
 *
 * Es solo lectura y tolerante: nunca lanza por una referencia inexistente o con forma inesperada; devuelve
 * null y Presentation responde el 404 genérico (sin revelar si la referencia existe). La infraestructura
 * valida la FORMA antes de comparar contra columnas `uuid` para no disparar un 22P02 en Postgres.
 *
 * Es la costura por la que el iframe no se acopla al dominio de shipments ni a cómo se almacena el pedido:
 * el día que el read-side se extraiga a un servicio, esta resolución viaja con él.
 */
interface PublicTrackingLocator
{
    /**
     * Token del seguimiento para la referencia dada (id externo del pedido | UUID del pedido | UUID del
     * envío), o null si ninguna referencia utilizable corresponde a un seguimiento.
     */
    public function tokenForReference(string $reference): ?string;
}
