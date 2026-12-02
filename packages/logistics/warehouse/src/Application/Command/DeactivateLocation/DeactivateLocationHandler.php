<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\DeactivateLocation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Pone una ubicación fuera de uso y publica el hecho al outbox.
 *
 * @implements CommandHandler<DeactivateLocation>
 */
final readonly class DeactivateLocationHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLocationRepository $locations,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DeactivateLocation);

        $location = $this->locations->findById(WarehouseLocationId::fromString($command->locationId));
        if ($location === null) {
            throw WarehouseException::because("No existe la ubicación {$command->locationId}.");
        }

        $location->deactivate();

        $this->locations->save($location);
        $this->recordEvents->record($location->releaseEvents(), 'warehouse.location');
    }
}
