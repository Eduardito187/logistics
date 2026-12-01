<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El chofer retomó una parada que había saltado: vuelve a Pending y pasa a ser atendible. Es la vuelta
 * atrás del skip, cuando el chofer decide intentar de nuevo.
 */
final readonly class DriverRouteStopUnskipped extends BaseDomainEvent
{
    public function __construct(
        string $routeId,
        public string $vehicleId,
        public string $shipmentId,
        public int $sequence,
        public int $stopsRemaining,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($routeId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.route_stop_unskipped';
    }

    public function payload(): array
    {
        return [
            'route_id' => $this->aggregateId,
            'vehicle_id' => $this->vehicleId,
            'shipment_id' => $this->shipmentId,
            'sequence' => $this->sequence,
            'stops_remaining' => $this->stopsRemaining,
        ];
    }
}
