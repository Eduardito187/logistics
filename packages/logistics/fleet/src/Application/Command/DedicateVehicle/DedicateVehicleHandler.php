<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\Command\DedicateVehicle;

use Logistics\Fleet\Domain\Contract\VehicleRepository;
use Logistics\Fleet\Domain\Exception\FleetException;
use Logistics\Fleet\Domain\ValueObject\VehicleId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Carga el vehículo y lo dedica a un cliente corporativo (o levanta la dedicación si no viene cliente),
 * luego persiste. Falla si el vehículo no existe.
 *
 * El save del repositorio y el append al outbox corren en la misma transacción que abre el decorador
 * transaccional del CommandBus; por eso acá no hay nada del framework.
 *
 * @implements CommandHandler<DedicateVehicle>
 */
final readonly class DedicateVehicleHandler implements CommandHandler
{
    public function __construct(
        private VehicleRepository $vehicles,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DedicateVehicle);

        $vehicle = $this->vehicles->findById(VehicleId::fromString($command->vehicleId));
        if ($vehicle === null) {
            throw FleetException::because("No existe el vehículo {$command->vehicleId}.");
        }

        $customerId = $command->customerId !== null ? trim($command->customerId) : '';
        if ($customerId === '') {
            // Sin cliente: se levanta la dedicación (vuelve a ser camión de uso general).
            $vehicle->clearDedication();
        } else {
            $vehicle->dedicateToCustomer($customerId, (string) $command->customerName);
        }

        $this->vehicles->save($vehicle);

        $this->recordEvents->record($vehicle->releaseEvents(), 'fleet.vehicle');
    }
}
