<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\MarkCarrierTripArrived;

use Logistics\Carriers\Domain\Contract\CarrierTripRepository;
use Logistics\Carriers\Domain\Exception\CarrierTripNotFound;
use Logistics\Carriers\Domain\ValueObject\CarrierTripId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Marca la llegada del viaje con la fila bloqueada (FOR UPDATE): reintentos simultáneos se serializan y el
 * segundo es un no-op (sin evento duplicado). Solo persiste y publica si hubo transición.
 *
 * @implements CommandHandler<MarkCarrierTripArrived>
 */
final readonly class MarkCarrierTripArrivedHandler implements CommandHandler
{
    public function __construct(
        private CarrierTripRepository $trips,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof MarkCarrierTripArrived);

        $trip = $this->trips->findByIdForUpdate(CarrierTripId::fromString($command->tripId));
        if ($trip === null) {
            throw CarrierTripNotFound::withId($command->tripId);
        }

        if (!$trip->markArrived($command->destinationMunicipality, $command->arrivedAt, $command->actorId)) {
            return;
        }

        $this->trips->save($trip);

        $this->recordEvents->record($trip->releaseEvents(), 'carriers.carrier_trip');
    }
}
