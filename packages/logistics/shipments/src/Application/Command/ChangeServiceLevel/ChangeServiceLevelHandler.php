<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\ChangeServiceLevel;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\ValueObject\ServiceLevel;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;

/**
 * Cambia el nivel de servicio (y el SLA) de un envío: carga el agregado, aplica los mutadores (que el
 * dominio valida: no en ejecución ni cerrado, e idempotentes), persiste y publica sus eventos al outbox.
 *
 * El save y el append corren en la misma transacción que abre el decorador transaccional del CommandBus
 * (Infrastructure); por eso acá no hay nada del framework.
 *
 * @implements CommandHandler<ChangeServiceLevel>
 */
final readonly class ChangeServiceLevelHandler implements CommandHandler
{
    public function __construct(
        private ShipmentRepository $shipments,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ChangeServiceLevel);

        $shipment = $this->shipments->findById(ShipmentId::fromString($command->shipmentId))
            ?? throw ShipmentsException::because("no existe el envío {$command->shipmentId}");

        $level = ServiceLevel::tryFromLoose($command->serviceLevel)
            ?? throw ShipmentsException::because("nivel de servicio inválido: {$command->serviceLevel}");

        $shipment->changeServiceLevel($level);

        if ($command->slaMinutes !== null) {
            $shipment->setSlaMinutes($command->slaMinutes);
        }

        $this->shipments->save($shipment);

        $this->recordEvents->record($shipment->releaseEvents(), 'shipments.shipment');
    }
}
