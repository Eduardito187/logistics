<?php

declare(strict_types=1);

namespace Logistics\Shipments\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * El cliente RETIRÓ el envío con su propio camión (modo customer_pickup_own_vehicle): el pedido se CERRÓ al
 * cargar en el vehículo del cliente, con prueba (foto/firma) del cliente. Es el hecho que cierra el ciclo
 * en este modo, equivalente a la entrega del chofer pero con evidencia del lado del cliente.
 *
 * El seguimiento lo proyecta como ENTREGADO (ver outbox: el coordinador cablea este nombre a tracking +
 * aviso al cliente, igual que `carriers.carrier_shipment_delivered`).
 */
final readonly class ShipmentPickedUpByCustomer extends BaseDomainEvent
{
    public function __construct(
        string $shipmentId,
        public string $evidenceKind,
        public string $evidenceReference,
        public string $capturedBy,
        public string $pickedUpAt,
        ?Uuid $eventId = null,
        ?DateTimeImmutable $occurredAt = null,
    ) {
        parent::__construct($shipmentId, $eventId, $occurredAt);
    }

    public function eventName(): string
    {
        return 'shipments.shipment_picked_up_by_customer';
    }

    public function payload(): array
    {
        return [
            'shipment_id' => $this->aggregateId,
            'evidence_kind' => $this->evidenceKind,
            'evidence_reference' => $this->evidenceReference,
            'captured_by' => $this->capturedBy,
            'picked_up_at' => $this->pickedUpAt,
        ];
    }
}
