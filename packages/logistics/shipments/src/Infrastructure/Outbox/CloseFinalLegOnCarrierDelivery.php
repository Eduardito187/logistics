<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\Outbox;

use Illuminate\Database\ConnectionInterface;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Throwable;

/**
 * Reactor outbox: cuando la transportadora cierra la entrega de un envío desde la app
 * (`carriers.carrier_shipment_delivered`), este contexto —dueño de los tramos— cierra el ÚLTIMO tramo
 * tercerizado (`third_party`) del itinerario, el que llega al cliente final por el camino DPN.
 *
 * El tramo final tercerizado es el de MAYOR `seq` con `haulage_mode = 'third_party'`; se marca `closed` con
 * su `arrived_at` = momento de entrega del tercero (`delivered_at` del hecho).
 *
 * Idempotente (solo cierra si todavía no está cerrado: reaplicar no reescribe la hora) y tolerante (si el
 * envío no tiene tramo tercerizado o la base falla, no hace nada y nunca lanza, para no trabar el relay). Es
 * una proyección del estado del tramo: NO reemite eventos al outbox.
 */
final readonly class CloseFinalLegOnCarrierDelivery implements MessageDispatcher
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'carriers.carrier_shipment_delivered') {
            return;
        }

        $payload = $message->payload();
        $shipmentId = $payload['shipment_id'] ?? null;
        $deliveredAt = $payload['delivered_at'] ?? null;

        if (!is_string($shipmentId) || trim($shipmentId) === '') {
            return;
        }

        $shipmentId = trim($shipmentId);
        $arrivedAt = is_string($deliveredAt) && trim($deliveredAt) !== '' ? trim($deliveredAt) : null;

        try {
            // Último tramo tercerizado del envío (el que entrega al cliente). Si no hay, nada que cerrar.
            /** @var \stdClass|null $leg */
            $leg = $this->connection->table('shipment_legs')
                ->where('shipment_id', $shipmentId)
                ->where('haulage_mode', 'third_party')
                ->orderByDesc('seq')
                ->first(['seq']);

            if ($leg === null) {
                return;
            }

            // Idempotente: solo cierra el que todavía no está cerrado (no reescribe la hora al reprocesar).
            $this->connection->table('shipment_legs')
                ->where('shipment_id', $shipmentId)
                ->where('seq', (int) $leg->seq)
                ->where('status', '!=', 'closed')
                ->update(['status' => 'closed', 'arrived_at' => $arrivedAt, 'updated_at' => $arrivedAt]);
        } catch (Throwable) {
            // Proyección best-effort: un fallo no traba el relay; el reintento del outbox la vuelve a aplicar.
        }
    }
}
