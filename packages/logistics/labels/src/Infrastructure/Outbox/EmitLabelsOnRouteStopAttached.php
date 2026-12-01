<?php

declare(strict_types=1);

namespace Logistics\Labels\Infrastructure\Outbox;

use Illuminate\Support\Facades\DB;
use Logistics\Labels\Application\Command\EmitOrderLabels\EmitOrderLabels;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Reactor outbox: cuando un envío se engancha a la ruta de un camión (`execution.route_stop_attached`) el
 * pedido queda AUTORIZADO para despacho (ver DispatchAuthorizationReader), que es la condición que exige
 * EmitOrderLabels. Entonces se emiten sus etiquetas AUTOMÁTICAMENTE.
 *
 * POR QUÉ existe: las etiquetas no se generaban solas; solo por la acción «pre-emitir» del admin o cuando
 * el app llamaba al LabelController. Y como el app ya no escanea en preparación (asignar vehículo abre la
 * entrega directo), un pedido podía planificarse, cargarse y salir en ruta SIN etiqueta, y recién al
 * intentar el POD se notaba —con el chofer sin impresora—. Enganchando la emisión al momento en que el
 * pedido entra a una ruta, la etiqueta existe ANTES de la carga física y la salida.
 *
 * Es ADITIVO y seguro: EmitOrderLabels es idempotente/parcial (emite solo lo autorizado y aún PENDING), así
 * que re-disparar por otro hermano/otra parada no duplica bultos. Tolerante: si no se resuelve el pedido del
 * envío, no hace nada (otro reactor o la pre-emisión del admin cubren el caso).
 */
final readonly class EmitLabelsOnRouteStopAttached implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'execution.route_stop_attached') {
            return;
        }

        $payload = $message->payload();
        $shipmentId = is_string($payload['shipment_id'] ?? null) ? $payload['shipment_id'] : '';
        if ($shipmentId === '') {
            return;
        }

        $orderNumber = $this->orderNumberFor($shipmentId);
        if ($orderNumber === null) {
            return;
        }

        // Idempotente/parcial aguas abajo: solo emite lo autorizado y aún pendiente del pedido.
        $this->commandBus->dispatch(new EmitOrderLabels($orderNumber));
    }

    /**
     * Número de pedido del envío: `order_reference` (agrega a los hermanos de multishipping bajo la orden) y,
     * si falta, `external_id`. Lectura cruzada tolerante: ante cualquier error, no resuelve (no emite).
     */
    private function orderNumberFor(string $shipmentId): ?string
    {
        try {
            $row = DB::table('shipments')
                ->where('id', $shipmentId)
                ->first(['order_reference', 'external_id']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $reference = is_string($row->order_reference ?? null) && $row->order_reference !== '' ? $row->order_reference : null;
        $external = is_string($row->external_id ?? null) && $row->external_id !== '' ? $row->external_id : null;

        return $reference ?? $external;
    }
}
