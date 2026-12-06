<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Throwable;

/**
 * Reactor outbox (OLA IV — glue): cuando REPOSICIÓN aprueba una orden de abastecimiento
 * (`replenishment.supply_order_approved`), ENVÍOS crea el envío de TRASPASO (CD → tienda) que mueve
 * la mercadería, reusando el único punto de ingreso de pedidos (ReceiveShipment, source `transfer`).
 *
 * No depende por composer del contexto emisor (replenishment): lee el payload PLANO del evento
 * (`supply_order_id`, `reference`, `origin_node_id`, `destination_node_id`, `lines[{sku, quantity}]`).
 *
 * Idempotente: ReceiveShipment lo es por (source, externalId) = ('transfer', reference), así que
 * reprocesar el mensaje no crea un envío nuevo. Tolerante: un fallo al construir el envío nunca lanza
 * (el outbox reentrega at-least-once y no se ensucia el dead-letter por el resto del fanout).
 *
 * El traspaso no tiene cliente final que reciba ni dirección real: se arma un destinatario/dirección
 * SINTÉTICOS a partir del nodo destino, y el ruteo real sale del `destinationNodeId`/`originNodeId`.
 */
final readonly class BuildTransferShipmentOnSupplyApproved implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'replenishment.supply_order_approved') {
            return;
        }

        $payload = $message->payload();

        $reference = is_string($payload['reference'] ?? null) ? trim($payload['reference']) : '';
        $destinationNodeId = is_string($payload['destination_node_id'] ?? null) ? trim($payload['destination_node_id']) : '';
        $originNodeId = is_string($payload['origin_node_id'] ?? null) ? trim($payload['origin_node_id']) : '';
        if ($reference === '' || $destinationNodeId === '') {
            return;
        }

        $lines = $this->linesFrom($payload['lines'] ?? null);
        if ($lines === []) {
            return;
        }

        try {
            $this->commandBus->dispatch(new ReceiveShipment(
                source: 'transfer',
                externalId: $reference,
                // Destinatario/dirección sintéticos: un traspaso no tiene cliente final; el destino real
                // es el nodo, que viaja aparte en destinationNodeId.
                customerName: 'Traspaso '.$reference,
                addressText: 'Nodo destino '.$destinationNodeId,
                lines: $lines,
                destinationNodeId: $destinationNodeId,
                originNodeId: $originNodeId !== '' ? $originNodeId : null,
            ));
        } catch (Throwable) {
            // Best-effort: un fallo al crear el envío de traspaso no debe interrumpir el resto del fanout.
        }
    }

    /**
     * Normaliza las líneas del payload plano a los DTO de ingreso. Cada línea aporta solo SKU y
     * cantidad (sin precio): el nombre de producto cae al propio SKU (el catálogo lo enriquece aguas
     * abajo). Las líneas sin SKU o con cantidad no positiva se descartan.
     *
     * @return list<ShipmentLineInput>
     */
    private function linesFrom(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $lines = [];
        foreach ($raw as $line) {
            if (!is_array($line)) {
                continue;
            }

            $sku = is_string($line['sku'] ?? null) ? trim($line['sku']) : '';
            $quantity = is_numeric($line['quantity'] ?? null) ? (int) $line['quantity'] : 0;
            if ($sku === '' || $quantity <= 0) {
                continue;
            }

            $lines[] = new ShipmentLineInput(
                sku: $sku,
                productName: $sku,
                quantity: $quantity,
            );
        }

        return $lines;
    }
}
