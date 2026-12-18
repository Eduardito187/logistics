<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Event\DriverRouteAssembled;
use Logistics\Execution\Domain\Event\DriverRouteStopAttached;
use Logistics\Execution\Domain\Event\DriverRouteStopCompleted;
use Logistics\Execution\Domain\Event\DriverRouteStopDetached;
use Logistics\Execution\Domain\Event\DriverRouteStopFailed;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/*
| Eventos de dominio de la hoja de ruta del chofer. Todos extienden BaseDomainEvent: se afirma el nombre
| del evento, el id del agregado (el routeId), el payload y el occurredAt. DriverRouteAssembled no recibe
| occurredAt: lo resuelve la base.
*/

const DRIVER_ROUTE_STOP_DATE = '2026-12-17';

it('DriverRouteAssembled expone el nombre, el agregado y el payload', function (): void {
    $event = new DriverRouteAssembled('route-1', 'vehicle-1', DRIVER_ROUTE_STOP_DATE, 5);

    expect($event)->toBeInstanceOf(BaseDomainEvent::class)
        ->and($event->eventName())->toBe('execution.driver_route_assembled')
        ->and($event->aggregateId())->toBe('route-1')
        ->and($event->vehicleId)->toBe('vehicle-1')
        ->and($event->routeDate)->toBe(DRIVER_ROUTE_STOP_DATE)
        ->and($event->stopCount)->toBe(5)
        ->and($event->occurredAt())->toBeInstanceOf(DateTimeImmutable::class)
        ->and($event->payload())->toBe([
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'route_date' => DRIVER_ROUTE_STOP_DATE,
            'stop_count' => 5,
        ]);
});

it('DriverRouteStopAttached conserva la secuencia y el total de paradas', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T10:00:00+00:00');
    $event = new DriverRouteStopAttached('route-1', 'vehicle-1', 'shipment-9', 3, 7, $occurredAt);

    expect($event->eventName())->toBe('execution.route_stop_attached')
        ->and($event->aggregateId())->toBe('route-1')
        ->and($event->occurredAt())->toBe($occurredAt)
        ->and($event->payload())->toBe([
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'shipment_id' => 'shipment-9',
            'sequence' => 3,
            'total_stops' => 7,
        ]);
});

it('DriverRouteStopDetached conserva la secuencia y el total de paradas', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T10:05:00+00:00');
    $event = new DriverRouteStopDetached('route-1', 'vehicle-1', 'shipment-9', 2, 6, $occurredAt);

    expect($event->eventName())->toBe('execution.route_stop_detached')
        ->and($event->occurredAt())->toBe($occurredAt)
        ->and($event->payload())->toBe([
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'shipment_id' => 'shipment-9',
            'sequence' => 2,
            'total_stops' => 6,
        ]);
});

it('DriverRouteStopCompleted lleva las paradas restantes', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T11:00:00+00:00');
    $event = new DriverRouteStopCompleted('route-1', 'vehicle-1', 'shipment-9', 4, 3, $occurredAt);

    expect($event->eventName())->toBe('execution.route_stop_completed')
        ->and($event->occurredAt())->toBe($occurredAt)
        ->and($event->payload())->toBe([
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'shipment_id' => 'shipment-9',
            'sequence' => 4,
            'stops_remaining' => 3,
        ]);
});

it('DriverRouteStopFailed lleva el motivo y las paradas restantes', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T11:30:00+00:00');
    $event = new DriverRouteStopFailed('route-1', 'vehicle-1', 'shipment-9', 4, 'cliente ausente', 3, $occurredAt);

    expect($event->eventName())->toBe('execution.route_stop_failed')
        ->and($event->occurredAt())->toBe($occurredAt)
        ->and($event->payload())->toBe([
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'shipment_id' => 'shipment-9',
            'sequence' => 4,
            'reason' => 'cliente ausente',
            'stops_remaining' => 3,
        ]);
});
