<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El tercerizado entregó UN envío de la carga del viaje, con prueba (foto + hora elegida). No cierra el
 * viaje entero: es el POD por envío del flujo tercerizado (OLA 2.1). El `tracking` cierra el envío con
 * esta evidencia y la hora; `notifications` avisa al cliente.
 *
 * El id del agregado es el id del viaje (como el resto de eventos de CarrierTrip); el payload lleva además
 * el `shipment_id` concreto, el `trip_id` explícito y la evidencia.
 */
final readonly class CarrierShipmentDelivered extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $shipmentId,
        public string $carrierId,
        public string $tripId,
        public string $deliveredAt,
        public ?string $evidencePhotoUrl,
        public ?string $evidenceId,
        public string $actorId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'carriers.carrier_shipment_delivered';
    }

    public function payload(): array
    {
        return [
            'shipment_id' => $this->shipmentId,
            'carrier_id' => $this->carrierId,
            'trip_id' => $this->tripId,
            'delivered_at' => $this->deliveredAt,
            'evidence_photo_url' => $this->evidencePhotoUrl,
            'evidence_id' => $this->evidenceId,
            'actor_id' => $this->actorId,
        ];
    }
}
