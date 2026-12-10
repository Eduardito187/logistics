<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetLocationKind;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\LocationKind;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Fija el tipo físico (estantería/estante/armario) de una ubicación: carga el agregado, le cambia el tipo y
 * lo guarda. `changeKind` no emite evento de dominio (atributo presentacional), así que `releaseEvents()`
 * queda vacío y no se toca el outbox/SAP; igual se graba por consistencia del patrón.
 *
 * @implements CommandHandler<SetLocationKind>
 */
final readonly class SetLocationKindHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLocationRepository $locations,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetLocationKind);

        $location = $this->locations->findById(WarehouseLocationId::fromString($command->locationId));
        if ($location === null) {
            throw WarehouseException::because("No existe la ubicación {$command->locationId}.");
        }

        $location->changeKind(LocationKind::fromLoose($command->kind));

        $this->locations->save($location);
        $this->recordEvents->record($location->releaseEvents(), 'warehouse.location');
    }
}
