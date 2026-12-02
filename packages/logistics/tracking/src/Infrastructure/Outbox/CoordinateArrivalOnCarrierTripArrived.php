<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Tracking\Application\Command\AdvanceTracking\AdvanceTracking;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Reactor outbox: cuando el viaje de un transportista llega a la ciudad de destino
 * (`carriers.carrier_trip_arrived`) cada envío de la carga pasa a «en destino, en coordinación»: el
 * proveedor coordinará la entrega final con el cliente. Lee la lista `shipment_ids` del payload y avanza
 * uno por uno por `shipmentId`, con el `arrived_at` del hecho como momento.
 *
 * Tolerante e idempotente: un envío sin seguimiento o cuyo estado no admite la transición se saltea (lo
 * decide AdvanceTracking); nunca lanza, para no trabar el relay por un envío fuera de flujo.
 */
final readonly class CoordinateArrivalOnCarrierTripArrived implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'carriers.carrier_trip_arrived') {
            return;
        }

        $payload = $message->payload();

        $shipmentIds = $payload['shipment_ids'] ?? null;
        if (!is_array($shipmentIds)) {
            return;
        }

        $arrivedAt = $payload['arrived_at'] ?? null;

        foreach ($shipmentIds as $shipmentId) {
            if (!is_string($shipmentId) || trim($shipmentId) === '') {
                continue;
            }

            $this->commandBus->dispatch(new AdvanceTracking(
                status: VisibleStatus::AtDestinationCoordinating,
                shipmentId: trim($shipmentId),
                occurredAt: is_string($arrivedAt) ? $arrivedAt : null,
            ));
        }
    }
}
