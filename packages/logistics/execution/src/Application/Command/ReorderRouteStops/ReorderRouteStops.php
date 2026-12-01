<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ReorderRouteStops;

use Logistics\Shared\Application\Command\Command;

/**
 * El chofer REORDENA las paradas pendientes/saltadas de su ruta. Las paradas terminales conservan su
 * posición; las pendientes se reubican en el orden dado. Emite execution.route_stops_reordered.
 */
final readonly class ReorderRouteStops implements Command
{
    /**
     * @param list<string> $shipmentIdsInOrder IDs de envíos de TODAS las paradas no-terminales, en nuevo orden
     */
    public function __construct(
        public string $vehicleId,
        public array $shipmentIdsInOrder,
        public string $occurredAt,
    ) {}
}
