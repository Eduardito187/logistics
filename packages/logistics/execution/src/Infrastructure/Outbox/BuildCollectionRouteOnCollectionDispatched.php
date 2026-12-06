<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Outbox;

use Logistics\Execution\Application\Command\BuildCollectionRoute\BuildCollectionRoute;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Reactor outbox (OLA IV — glue): cuando REPOSICIÓN despacha una orden de recojo
 * (`replenishment.collection_order_dispatched`), EJECUCIÓN arma la ruta de RECOJO del camión: pasa por
 * los comercios de origen a levantar mercadería y la consolida en el nodo destino (BuildCollectionRoute).
 *
 * No depende por composer del contexto emisor (replenishment): lee el payload PLANO del evento
 * (`collection_order_id`, `reference`, `vehicle_id`, `date`, `pickups[{node_id, lat, lng, address}]`,
 * `consolidation_node_id`, `consolidation_geo`).
 *
 * Idempotente: BuildCollectionRoute lo es por vehículo + día (una ruta abierta por camión y día), así
 * que reprocesar el mensaje no duplica la ruta. Tolerante: un fallo al armar la ruta nunca lanza (el
 * outbox reentrega at-least-once y no se ensucia el dead-letter por el resto del fanout).
 */
final readonly class BuildCollectionRouteOnCollectionDispatched implements MessageDispatcher
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'replenishment.collection_order_dispatched') {
            return;
        }

        $payload = $message->payload();

        $vehicleId = is_string($payload['vehicle_id'] ?? null) ? trim($payload['vehicle_id']) : '';
        $date = is_string($payload['date'] ?? null) ? trim($payload['date']) : '';
        $consolidationNodeId = is_string($payload['consolidation_node_id'] ?? null) ? trim($payload['consolidation_node_id']) : '';
        if ($vehicleId === '' || $date === '' || $consolidationNodeId === '') {
            return;
        }

        $pickups = $this->pickupsFrom($payload['pickups'] ?? null);
        if ($pickups === []) {
            return;
        }

        try {
            $this->commandBus->dispatch(new BuildCollectionRoute(
                vehicleId: $vehicleId,
                date: $date,
                pickups: $pickups,
                consolidationNodeId: $consolidationNodeId,
                consolidationGeo: $this->geoFrom($payload['consolidation_geo'] ?? null),
            ));
        } catch (Throwable) {
            // Best-effort: un fallo al armar la ruta de recojo no debe interrumpir el resto del fanout.
        }
    }

    /**
     * Normaliza las paradas de recojo del payload plano. Cada parada necesita `node_id`; lat, lng y
     * address son opcionales. Las paradas sin `node_id` se descartan.
     *
     * @return list<array{node_id: string, lat?: float|null, lng?: float|null, address?: string|null}>
     */
    private function pickupsFrom(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $pickups = [];
        foreach ($raw as $pickup) {
            if (!is_array($pickup)) {
                continue;
            }

            $nodeId = is_string($pickup['node_id'] ?? null) ? trim($pickup['node_id']) : '';
            if ($nodeId === '') {
                continue;
            }

            $pickups[] = [
                'node_id' => $nodeId,
                'lat' => is_numeric($pickup['lat'] ?? null) ? (float) $pickup['lat'] : null,
                'lng' => is_numeric($pickup['lng'] ?? null) ? (float) $pickup['lng'] : null,
                'address' => is_string($pickup['address'] ?? null) ? $pickup['address'] : null,
            ];
        }

        return $pickups;
    }

    /**
     * Normaliza el punto geográfico de consolidación (opcional). Devuelve null si no viene o no tiene
     * ambas coordenadas numéricas.
     *
     * @return array{lat?: float|null, lng?: float|null}|null
     */
    private function geoFrom(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $lat = is_numeric($raw['lat'] ?? null) ? (float) $raw['lat'] : null;
        $lng = is_numeric($raw['lng'] ?? null) ? (float) $raw['lng'] : null;
        if ($lat === null || $lng === null) {
            return null;
        }

        return ['lat' => $lat, 'lng' => $lng];
    }
}
