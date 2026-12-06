<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetLocationGeometry;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Asigna la geometría espacial de una ubicación (OLA VI, F11.1): carga el agregado, le asigna el BinGeometry
 * (que valida posición/tamaño/capacidad) y lo guarda, publicando el evento del agregado al outbox.
 *
 * @implements CommandHandler<SetLocationGeometry>
 */
final readonly class SetLocationGeometryHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLocationRepository $locations,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetLocationGeometry);

        $location = $this->locations->findById(WarehouseLocationId::fromString($command->locationId));
        if ($location === null) {
            throw WarehouseException::because("No existe la ubicación {$command->locationId}.");
        }

        $location->assignGeometry(BinGeometry::of(
            $command->x,
            $command->y,
            $command->z,
            $command->w,
            $command->d,
            $command->h,
            $command->maxWeightKg,
            $command->maxVolumeM3,
        ));

        $this->locations->save($location);
        $this->recordEvents->record($location->releaseEvents(), 'warehouse.location');
    }
}
