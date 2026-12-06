<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Query\GetPublicTrackingByReference;

use Logistics\Shared\Application\Query\Query;

/**
 * Consulta la foto del enlace público a partir de una referencia de PEDIDO: el id externo del pedido, el
 * UUID del pedido o el UUID del envío. Sirve al iframe embebible, que recibe la referencia que el cliente
 * ya conoce y no debe manejar el token opaco.
 *
 * Resuelve referencia → token (una consulta indexada, cacheada) y luego sale del MISMO caché de lectura por
 * token que la página por token: el polling del iframe no recalcula nada.
 */
final readonly class GetPublicTrackingByReference implements Query
{
    public function __construct(
        public string $reference,
    ) {}
}
