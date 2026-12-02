<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Reactor outbox: cuando un envío se cierra porque el CLIENTE lo retira con su propio vehículo
 * (`shipments.shipment_picked_up_by_customer`, modalidad customer_pickup_own_vehicle), el seguimiento de
 * ese envío pasa a ENTREGADO. Lee el `shipment_id` del payload y usa el `picked_up_at` del hecho como
 * momento de la entrega. El envío ya quedó DELIVERED en shipments (autoritativo); esto proyecta el estado
 * visible para el cliente.
 *
 * Tolerante e idempotente: un envío sin seguimiento o cuyo estado no admite la transición se saltea (lo
 * decide AdvanceTracking); nunca lanza, para no trabar el relay.
 */
final readonly class DeliverShipmentOnCustomerPickup implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'shipments.shipment_picked_up_by_customer') {
            return;
        }

        $payload = $message->payload();

        $shipmentId = $payload['shipment_id'] ?? null;
        if (!is_string($shipmentId) || trim($shipmentId) === '') {
            return;
        }

        $pickedUpAt = $payload['picked_up_at'] ?? null;

        $this->commandBus->dispatch(new AdvanceTracking(
            status: VisibleStatus::Delivered,
            shipmentId: trim($shipmentId),
            occurredAt: is_string($pickedUpAt) ? $pickedUpAt : null,
        ));
    }
}
