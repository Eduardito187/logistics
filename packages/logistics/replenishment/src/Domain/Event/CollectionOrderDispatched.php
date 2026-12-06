<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La orden de recojo multi-origen se DESPACHÓ: se le asignó vehículo y fecha. Evento PIN: lo consume
 * `execution` por el outbox (reactor escrito por el coordinador) para despachar
 * `BuildCollectionRoute(vehicleId, date, pickups, consolidationNodeId, consolidationGeo)` — contrato ya
 * existente en execution: arma la ruta del vehículo que recorre los N orígenes y consolida en el nodo.
 *
 * El contrato del payload debe mantenerse EXACTO:
 * `{"collection_order_id","reference","vehicle_id","date","pickups":[{"node_id","lat","lng","address"}],`
 * `"consolidation_node_id","consolidation_geo":null}`.
 * `consolidation_geo` queda en null: execution resuelve la geo del nodo de consolidación de su propia red.
 */
final readonly class CollectionOrderDispatched extends BaseDomainEvent
{
    /**
     * @param list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}> $pickups
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $vehicleId,
        public string $date,
        public array $pickups,
        public string $consolidationNodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.collection_order_dispatched';
    }

    public function payload(): array
    {
        return [
            'collection_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'vehicle_id' => $this->vehicleId,
            'date' => $this->date,
            'pickups' => $this->pickups,
            'consolidation_node_id' => $this->consolidationNodeId,
            // execution resuelve la geo del nodo de consolidación de su propia red.
            'consolidation_geo' => null,
        ];
    }
}
