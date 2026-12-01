<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El chofer saltó una parada temporalmente (vuelve más tarde). La parada queda como SKIPPED y no cuenta
 * como pendiente para el avance, pero sigue en la ruta y puede retomarse.
 */
final readonly class DriverRouteStopSkipped extends BaseDomainEvent
{
    public function __construct(
        string $routeId,
        public string $vehicleId,
        public string $shipmentId,
        public int $sequence,
        public ?string $reason,
        public int $stopsRemaining,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($routeId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.route_stop_skipped';
    }

    public function payload(): array
    {
        return [
            'route_id' => $this->aggregateId,
            'vehicle_id' => $this->vehicleId,
            'shipment_id' => $this->shipmentId,
            'sequence' => $this->sequence,
            'reason' => $this->reason,
            'stops_remaining' => $this->stopsRemaining,
        ];
    }
}
