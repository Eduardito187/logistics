<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Event\DeliveryIssueReported;
use Logistics\Execution\Domain\Event\DeliveryOpened;
use Logistics\Execution\Domain\Event\ShipmentDroppedAtStore;
use Logistics\Execution\Domain\Event\ShipmentHandedToCarrier;
use Logistics\Execution\Domain\Event\ShipmentLegClosed;
use Logistics\Execution\Domain\Event\VehicleIncidentReported;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/*
| Eventos de dominio de la entrega y del itinerario del envío. Extienden BaseDomainEvent: se afirma el
| nombre del evento, el id del agregado, los getters y el shape del payload. Los eventos de handoff/tramo
| incluyen occurred_at en ISO-8601 dentro del payload.
*/

it('DeliveryOpened marca el envío que entró en ejecución', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T08:00:00+00:00');
    $event = new DeliveryOpened('delivery-1', 'shipment-9', 'vehicle-1', $occurredAt);

    expect($event)->toBeInstanceOf(BaseDomainEvent::class)
        ->and($event->eventName())->toBe('execution.delivery_opened')
        ->and($event->aggregateId())->toBe('delivery-1')
        ->and($event->occurredAt())->toBe($occurredAt)
        ->and($event->payload())->toBe([
            'delivery_id' => 'delivery-1',
            'shipment_id' => 'shipment-9',
            'vehicle_id' => 'vehicle-1',
        ]);
});

it('DeliveryIssueReported acepta datos opcionales null y los refleja en el payload', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T09:00:00+00:00');
    $event = new DeliveryIssueReported('issue-1', 'shipment-9', 'delay', null, null, null, null, $occurredAt);

    expect($event->eventName())->toBe('execution.delivery_issue_reported')
        ->and($event->aggregateId())->toBe('issue-1')
        ->and($event->payload())->toBe([
            'issue_id' => 'issue-1',
            'shipment_id' => 'shipment-9',
            'type' => 'delay',
            'note' => null,
            'lat' => null,
            'lng' => null,
            'photo_path' => null,
        ]);
});

it('DeliveryIssueReported conserva nota, GPS y foto cuando vienen', function (): void {
    $event = new DeliveryIssueReported('issue-1', 'shipment-9', 'damage', 'caja mojada', -16.5, -68.15, 'photos/x.jpg', new DateTimeImmutable('2026-12-17T09:00:00+00:00'));

    expect($event->payload())->toBe([
        'issue_id' => 'issue-1',
        'shipment_id' => 'shipment-9',
        'type' => 'damage',
        'note' => 'caja mojada',
        'lat' => -16.5,
        'lng' => -68.15,
        'photo_path' => 'photos/x.jpg',
    ]);
});

it('ShipmentDroppedAtStore por defecto no reporta faltantes', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T12:00:00+00:00');
    $event = new ShipmentDroppedAtStore('delivery-1', 'shipment-9', 'node-7', 'vehicle-1', $occurredAt);

    expect($event->eventName())->toBe('execution.shipment_dropped_at_store')
        ->and($event->missingUnits)->toBe([])
        ->and($event->payload())->toBe([
            'delivery_id' => 'delivery-1',
            'shipment_id' => 'shipment-9',
            'node_id' => 'node-7',
            'destination_node_id' => 'node-7',
            'vehicle_id' => 'vehicle-1',
            'missing_units' => [],
        ]);
});

it('ShipmentDroppedAtStore informa los faltantes declarados', function (): void {
    $missing = [['unit_id' => 'unit-1', 'reason' => 'no cabía']];
    $event = new ShipmentDroppedAtStore('delivery-1', 'shipment-9', 'node-7', 'vehicle-1', new DateTimeImmutable('2026-12-17T12:00:00+00:00'), $missing);

    expect($event->payload()['missing_units'])->toBe($missing);
});

it('ShipmentHandedToCarrier acepta carrier nulo e incluye occurred_at ISO en el payload', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T13:00:00+00:00');
    $event = new ShipmentHandedToCarrier('delivery-1', 'shipment-9', null, 'node-hub', $occurredAt);

    expect($event->eventName())->toBe('execution.shipment_handed_to_carrier')
        ->and($event->carrierId)->toBeNull()
        ->and($event->payload())->toBe([
            'delivery_id' => 'delivery-1',
            'shipment_id' => 'shipment-9',
            'carrier_id' => null,
            'node_id' => 'node-hub',
            'occurred_at' => $occurredAt->format(DATE_ATOM),
        ]);
});

it('ShipmentLegClosed lleva la posición del tramo y occurred_at ISO', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T14:00:00+00:00');
    $event = new ShipmentLegClosed('delivery-1', 'shipment-9', 2, 'node-mid', $occurredAt);

    expect($event->eventName())->toBe('execution.shipment_leg_closed')
        ->and($event->seq)->toBe(2)
        ->and($event->payload())->toBe([
            'delivery_id' => 'delivery-1',
            'shipment_id' => 'shipment-9',
            'seq' => 2,
            'node_id' => 'node-mid',
            'occurred_at' => $occurredAt->format(DATE_ATOM),
        ]);
});

it('VehicleIncidentReported conserva la lista de envíos afectados y los campos por severidad', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T15:00:00+00:00');
    $affected = ['shipment-1', 'shipment-2'];
    $event = new VehicleIncidentReported('incident-1', 'route-1', 'vehicle-1', 'MAJOR', 'breakdown', 'motor', -16.5, -68.15, $affected, '2026-12-18', null, $occurredAt);

    expect($event->eventName())->toBe('execution.vehicle_incident_reported')
        ->and($event->aggregateId())->toBe('incident-1')
        ->and($event->affectedShipmentIds)->toBe($affected)
        ->and($event->payload())->toBe([
            'incident_id' => 'incident-1',
            'route_id' => 'route-1',
            'vehicle_id' => 'vehicle-1',
            'severity' => 'MAJOR',
            'type' => 'breakdown',
            'note' => 'motor',
            'lat' => -16.5,
            'lng' => -68.15,
            'affected_shipment_ids' => $affected,
            'reschedule_date' => '2026-12-18',
            'delay_minutes' => null,
        ]);
});
