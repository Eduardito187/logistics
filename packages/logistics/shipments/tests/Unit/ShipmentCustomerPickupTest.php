<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\Event\ShipmentPickedUpByCustomer;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\Model\Shipment;
use Logistics\Shipments\Domain\Model\ShipmentLine;
use Logistics\Shipments\Domain\ValueObject\Address;
use Logistics\Shipments\Domain\ValueObject\AddressConfidence;
use Logistics\Shipments\Domain\ValueObject\Customer;
use Logistics\Shipments\Domain\ValueObject\CustomerPickupEvidence;
use Logistics\Shipments\Domain\ValueObject\CustomerPickupProofKind;
use Logistics\Shipments\Domain\ValueObject\OrderSource;
use Logistics\Shipments\Domain\ValueObject\ProductName;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;
use Logistics\Shipments\Domain\ValueObject\ShipmentLineId;
use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;
use Logistics\Shipments\Domain\ValueObject\Sku;
use Logistics\Shipments\Domain\ValueObject\SourceReference;
use Logistics\Shipments\Domain\ValueObject\TransportMode;

/** Recibe un envío B2B con la modalidad de transporte dada (default own_fleet). */
function pickupShipment(?TransportMode $mode = null, int $quantity = 2): Shipment
{
    return Shipment::receive(
        ShipmentId::generate(),
        OrderSource::Sap,
        SourceReference::of(OrderSource::Sap, 'DM-260099001'),
        Customer::of('Ferretería Andina SRL', '1023456 SC', '+591 70011223', 'compras@andina.bo'),
        Address::of('Parque Industrial PI-7', 'Galpón 3'),
        AddressConfidence::of(80),
        [ShipmentLine::create(ShipmentLineId::generate(), Sku::of('LG-GT32'), ProductName::of('Heladera LG'), $quantity)],
        null,
        null,
        null,
        null,
        null,
        $mode,
        'a1f1c2d3-0000-7000-8000-000000000001',
    );
}

it('defaults the transport mode to own fleet and carries the business account id', function (): void {
    $shipment = pickupShipment();

    expect($shipment->transportMode())->toBe(TransportMode::OwnFleet)
        ->and($shipment->businessAccountId())->toBe('a1f1c2d3-0000-7000-8000-000000000001');
});

it('closes the shipment when the customer loads their own vehicle, with the customer evidence', function (): void {
    $shipment = pickupShipment(TransportMode::CustomerPickupOwnVehicle);
    $shipment->releaseEvents();

    $shipment->closeByCustomerPickup(CustomerPickupEvidence::of(
        CustomerPickupProofKind::Signature,
        'evidence/pickup/andina-2026-12-01.jpg',
        'Juan Mamani (CI 1023456 SC)',
        new DateTimeImmutable('2026-12-01T10:30:00-04:00'),
    ));

    expect($shipment->status())->toBe(ShipmentStatus::Delivered);

    $events = $shipment->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ShipmentPickedUpByCustomer::class);

    /** @var ShipmentPickedUpByCustomer $event */
    $event = $events[0];
    expect($event->eventName())->toBe('shipments.shipment_picked_up_by_customer')
        ->and($event->payload()['evidence_kind'])->toBe('signature')
        ->and($event->payload()['captured_by'])->toBe('Juan Mamani (CI 1023456 SC)')
        ->and($event->payload()['picked_up_at'])->toBe('2026-12-01T10:30:00-04:00');
});

it('rejects the customer-pickup close when the shipment is not in that transport mode', function (): void {
    $shipment = pickupShipment(TransportMode::OwnFleet);

    $shipment->closeByCustomerPickup(CustomerPickupEvidence::of(
        CustomerPickupProofKind::Photo,
        'evidence/x.jpg',
        'Alguien',
    ));
})->throws(ShipmentsException::class, 'customer_pickup_own_vehicle');

it('rejects closing twice (already closed)', function (): void {
    $shipment = pickupShipment(TransportMode::CustomerPickupOwnVehicle);
    $evidence = CustomerPickupEvidence::of(CustomerPickupProofKind::Photo, 'evidence/x.jpg', 'Juan');

    $shipment->closeByCustomerPickup($evidence);
    $shipment->closeByCustomerPickup($evidence);
})->throws(ShipmentsException::class);

it('requires a reference and who captured the customer evidence', function (): void {
    expect(fn () => CustomerPickupEvidence::of(CustomerPickupProofKind::Photo, '   ', 'Juan'))
        ->toThrow(ShipmentsException::class)
        ->and(fn () => CustomerPickupEvidence::of(CustomerPickupProofKind::Photo, 'evidence/x.jpg', '  '))
        ->toThrow(ShipmentsException::class);
});

it('closes offline with a pending photo (empty reference) and still records who captured it', function (): void {
    // Offline-first (igual que el POD asíncrono): sin red la foto todavía no subió, así que no hay
    // referencia; el cierre se registra como foto PENDIENTE y el binario llega después por la cola de fotos.
    $evidence = CustomerPickupEvidence::photoPending('Juan Mamani (CI 1023456 SC)');

    expect($evidence->kind)->toBe(CustomerPickupProofKind::Photo)
        ->and($evidence->isPhotoPending())->toBeTrue()
        ->and($evidence->reference)->toBe('');

    $shipment = pickupShipment(TransportMode::CustomerPickupOwnVehicle);
    $shipment->releaseEvents();
    $shipment->closeByCustomerPickup($evidence);

    expect($shipment->status())->toBe(ShipmentStatus::Delivered);

    $events = $shipment->releaseEvents();
    /** @var ShipmentPickedUpByCustomer $event */
    $event = $events[0];
    expect($event->payload()['evidence_kind'])->toBe('photo')
        ->and($event->payload()['evidence_reference'])->toBe('')
        ->and($event->payload()['captured_by'])->toBe('Juan Mamani (CI 1023456 SC)');
});

it('still requires who captured the pending-photo evidence', function (): void {
    expect(fn () => CustomerPickupEvidence::photoPending('   '))
        ->toThrow(ShipmentsException::class);
});

it('overrides the transport mode per order while not in execution', function (): void {
    $shipment = pickupShipment(TransportMode::OwnFleet);

    $shipment->changeTransportMode(TransportMode::CustomerPickupOwnVehicle);
    expect($shipment->transportMode())->toBe(TransportMode::CustomerPickupOwnVehicle);

    // En ejecución ya no se puede cambiar.
    $shipment->startExecution();
    expect(fn () => $shipment->changeTransportMode(TransportMode::OwnFleet))
        ->toThrow(ShipmentsException::class);
});
