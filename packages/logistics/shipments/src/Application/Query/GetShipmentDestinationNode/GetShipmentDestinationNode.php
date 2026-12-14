<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentDestinationNode;

use Logistics\Shared\Application\Query\Query;

/**
 * Nodo destino de un envío por su id. Devuelve el id del nodo (string) o null si el envío no existe o no
 * tiene nodo destino. Lo usa el alcance por tienda del POD (ejecución) sin tocar el esquema de `shipments`.
 */
final readonly class GetShipmentDestinationNode implements Query
{
    public function __construct(
        public string $shipmentId,
    ) {}
}
