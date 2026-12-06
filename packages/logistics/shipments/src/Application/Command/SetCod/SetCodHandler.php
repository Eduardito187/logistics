<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\SetCod;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\Model\Shipment;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;

/**
 * Fija/edita el COD de un envío o de todos los hermanos de una orden: resuelve el objetivo por id o por
 * referencia de orden, aplica `setCod()` (que el dominio valida: no editable sobre un envío cerrado y es
 * idempotente), persiste y publica sus eventos al outbox.
 *
 * El save y el append corren en la misma transacción que abre el decorador transaccional del CommandBus
 * (Infrastructure); por eso acá no hay nada del framework.
 *
 * @implements CommandHandler<SetCod>
 */
final readonly class SetCodHandler implements CommandHandler
{
    public function __construct(
        private ShipmentRepository $shipments,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetCod);

        foreach ($this->resolve($command) as $shipment) {
            $shipment->setCod($command->codAmountCents, $command->codCurrency);

            $this->shipments->save($shipment);

            $this->recordEvents->record($shipment->releaseEvents(), 'shipments.shipment');
        }
    }

    /**
     * Resuelve los envíos objetivo: el envío por id, o todos los hermanos por referencia de orden. Exige
     * exactamente uno de los dos identificadores y que exista al menos un envío.
     *
     * @return list<Shipment>
     */
    private function resolve(SetCod $command): array
    {
        $shipmentId = $command->shipmentId !== null ? trim($command->shipmentId) : '';
        $orderReference = $command->orderReference !== null ? trim($command->orderReference) : '';

        if ($shipmentId !== '') {
            $shipment = $this->shipments->findById(ShipmentId::fromString($shipmentId))
                ?? throw ShipmentsException::because("no existe el envío {$shipmentId}");

            return [$shipment];
        }

        if ($orderReference !== '') {
            $shipments = $this->shipments->findByOrderReference($orderReference);
            if ($shipments === []) {
                throw ShipmentsException::because("no hay envíos para la orden {$orderReference}");
            }

            return $shipments;
        }

        throw ShipmentsException::because('SetCod requiere shipment_id u order_reference');
    }
}
