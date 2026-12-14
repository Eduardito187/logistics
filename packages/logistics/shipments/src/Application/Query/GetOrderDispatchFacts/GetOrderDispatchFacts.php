<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetOrderDispatchFacts;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shipments\Application\ReadModel\ShipmentDispatchFactView;

/**
 * Hechos de despacho de los envíos de un pedido (uno por destino), por su `order_reference`. Devuelve una
 * lista de {@see ShipmentDispatchFactView} (vacía si no hay envíos).
 */
final readonly class GetOrderDispatchFacts implements Query
{
    public function __construct(
        public string $orderReference,
    ) {}
}
