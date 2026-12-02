<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Reactor outbox: cuando un transportista entrega un envío (`carriers.carrier_shipment_delivered`) el
 * seguimiento de ese envío pasa a ENTREGADO. Lee el `shipment_id` del payload y avanza con el
 * `delivered_at` del hecho como momento de la entrega (fija `delivered_at` en el agregado).
 *
 * Tolerante e idempotente: un envío sin seguimiento o cuyo estado no admite la transición se saltea (lo
 * decide AdvanceTracking); nunca lanza, para no trabar el relay por un envío fuera de flujo.
 */
final readonly class DeliverShipmentOnCarrierDelivery implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'carriers.carrier_shipment_delivered') {
            return;
        }

        $payload = $message->payload();

        $shipmentId = $payload['shipment_id'] ?? null;
        if (!is_string($shipmentId) || trim($shipmentId) === '') {
            return;
        }

        $deliveredAt = $payload['delivered_at'] ?? null;

        $this->commandBus->dispatch(new AdvanceTracking(
            status: VisibleStatus::Delivered,
            shipmentId: trim($shipmentId),
            occurredAt: is_string($deliveredAt) ? $deliveredAt : null,
        ));
    }
}
