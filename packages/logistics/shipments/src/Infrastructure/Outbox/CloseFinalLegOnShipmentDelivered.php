<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\Outbox;

use Illuminate\Database\ConnectionInterface;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Throwable;

/**
 * Reactor outbox: cuando la ejecución entrega el envío al cliente con prueba de entrega
 * (`execution.shipment_delivered`), este contexto —dueño de los tramos— cierra el ÚLTIMO tramo de FLOTA
 * PROPIA (`own_fleet`) del itinerario, el que llega al cliente final (CD→cliente directo o el nuevo tramo
 * tienda→cliente). Ese tramo quedaba abierto en la proyección porque nadie lo cerraba al entregar.
 *
 * El tramo final propio es el de MAYOR `seq` con `haulage_mode = 'own_fleet'` que todavía NO esté `closed`;
 * se marca `closed` con su `arrived_at` = momento de la entrega (`occurred_at` del hecho).
 *
 * NO toca el tramo final tercerizado: ese lo cierra {@see CloseFinalLegOnCarrierDelivery} al reaccionar a
 * `carriers.carrier_shipment_delivered`. Al filtrar por `haulage_mode = 'own_fleet'`, los dos reactores
 * trabajan sobre tramos distintos y nunca se pisan (no hay doble cierre del mismo tramo).
 *
 * Idempotente (solo cierra el que aún no está cerrado: reaplicar no reescribe la hora) y tolerante (si el
 * envío no tiene tramo propio abierto o la base falla, no hace nada y nunca lanza, para no trabar el relay).
 * Es una proyección del estado del tramo: NO reemite eventos al outbox.
 */
final readonly class CloseFinalLegOnShipmentDelivered implements MessageDispatcher
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'execution.shipment_delivered') {
            return;
        }

        $payload = $message->payload();
        $shipmentId = $payload['shipment_id'] ?? null;
        $occurredAt = $payload['occurred_at'] ?? null;

        if (!is_string($shipmentId) || trim($shipmentId) === '') {
            return;
        }

        $shipmentId = trim($shipmentId);
        $arrivedAt = is_string($occurredAt) && trim($occurredAt) !== '' ? trim($occurredAt) : null;

        try {
            // Último tramo de flota propia del envío (el que entrega al cliente). Si no hay, nada que cerrar.
            /** @var \stdClass|null $leg */
            $leg = $this->connection->table('shipment_legs')
                ->where('shipment_id', $shipmentId)
                ->where('haulage_mode', 'own_fleet')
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
