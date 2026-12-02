<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El chofer reordenó las paradas pendientes de su ruta. La nueva secuencia es la que el chofer eligió
 * para optimizar el recorrido o adaptarse a condiciones del terreno.
 */
final readonly class DriverRouteStopsReordered extends BaseDomainEvent
{
    /**
     * @param list<string> $newOrder Shipment IDs en el nuevo orden
     */
    public function __construct(
        string $routeId,
        public string $vehicleId,
        public array $newOrder,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($routeId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.route_stops_reordered';
    }

    public function payload(): array
    {
        return [
            'route_id' => $this->aggregateId,
            'vehicle_id' => $this->vehicleId,
            'new_order' => $this->newOrder,
        ];
    }
}
