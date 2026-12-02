<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\CreateLocation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;

/**
 * Da de alta una ubicación nueva. Garantiza la unicidad del código por nodo (el índice único es el
 * respaldo) y publica los eventos del agregado al outbox.
 *
 * @implements CommandHandler<CreateLocation>
 */
final readonly class CreateLocationHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLocationRepository $locations,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof CreateLocation);

        $code = strtoupper(trim($command->code));
        if ($this->locations->codeExists($command->nodeId, $code)) {
            throw WarehouseException::because("Ya existe la ubicación {$code} en ese nodo.");
        }

        $location = WarehouseLocation::create(
            $this->locations->nextIdentity(),
            $command->nodeId,
            $command->code,
            LocationPath::of($command->zone, $command->aisle, $command->rack, $command->bin),
        );

        $this->locations->save($location);
        $this->recordEvents->record($location->releaseEvents(), 'warehouse.location');
    }
}
