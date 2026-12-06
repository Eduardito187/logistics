<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentItinerary;

use Logistics\Shared\Application\Query\Query;

/**
 * Itinerario multi-tramo de un envío para la exposición (endpoint app + ficha admin): devuelve los tramos en
 * orden de recorrido, con nombres legibles y su punto de control (OLA VII — los 6 puntos de control).
 */
final readonly class GetShipmentItinerary implements Query
{
    public function __construct(
        public string $shipmentId,
    ) {}
}
