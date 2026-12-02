<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\RecordCarrierShipmentDelivery;

use Logistics\Carriers\Domain\Contract\CarrierTripRepository;
use Logistics\Carriers\Domain\Exception\CarrierTripNotFound;
use Logistics\Carriers\Domain\ValueObject\CarrierTripId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra el POD por envío del tercerizado con la fila del viaje bloqueada (FOR UPDATE): reintentos
 * simultáneos del mismo envío se serializan y el segundo es un no-op (sin evento ni fila duplicada). Solo
 * persiste la evidencia y publica el evento si hubo una entrega nueva.
 *
 * @implements CommandHandler<RecordCarrierShipmentDelivery>
 */
final readonly class RecordCarrierShipmentDeliveryHandler implements CommandHandler
{
    public function __construct(
        private CarrierTripRepository $trips,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RecordCarrierShipmentDelivery);

        $tripId = CarrierTripId::fromString($command->tripId);

        $trip = $this->trips->findByIdForUpdate($tripId);
        if ($trip === null) {
            throw CarrierTripNotFound::withId($command->tripId);
        }

        // Se normaliza igual que el agregado para que la fila persistida coincida con el set de entregados.
        $shipmentId = strtolower(trim($command->shipmentId));

        $recorded = $trip->recordShipmentDelivery(
            $shipmentId,
            $command->evidencePhotoUrl,
            $command->evidenceId,
            $command->deliveredAt,
            $command->actorId,
        );
        if (!$recorded) {
            return;
        }

        $this->trips->recordDelivery(
            $tripId,
            $shipmentId,
            $command->evidencePhotoUrl !== null && trim($command->evidencePhotoUrl) !== '' ? trim($command->evidencePhotoUrl) : null,
            $command->evidenceId !== null && trim($command->evidenceId) !== '' ? trim($command->evidenceId) : null,
            $command->deliveredAt,
            $command->actorId,
        );

        $this->recordEvents->record($trip->releaseEvents(), 'carriers.carrier_trip');
    }
}
