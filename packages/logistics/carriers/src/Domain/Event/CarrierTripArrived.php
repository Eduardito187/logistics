<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El viaje tercerizado llegó a la ciudad destino (hito de coordinación de OLA 2.2): "llegó a tu ciudad, el
 * proveedor te contactará". No cierra el viaje; marca la llegada a nivel viaje. `tracking` pone el estado
 * "en destino / en coordinación" y `notifications` avisa al cliente con el contacto del proveedor.
 *
 * El id del agregado es el id del viaje; el payload lleva los `shipment_ids` de la carga para que los
 * reactores aguas abajo actúen sobre cada envío a bordo.
 */
final readonly class CarrierTripArrived extends BaseDomainEvent
{
    /**
     * @param list<string> $shipmentIds
     */
    public function __construct(
        string $aggregateId,
        public string $carrierId,
        public string $tripId,
        public ?string $destinationMunicipality,
        public string $arrivedAt,
        public string $actorId,
        public array $shipmentIds,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'carriers.carrier_trip_arrived';
    }

    public function payload(): array
    {
        return [
            'carrier_id' => $this->carrierId,
            'trip_id' => $this->tripId,
            'destination_municipality' => $this->destinationMunicipality,
            'arrived_at' => $this->arrivedAt,
            'actor_id' => $this->actorId,
            'shipment_ids' => $this->shipmentIds,
        ];
    }
}
