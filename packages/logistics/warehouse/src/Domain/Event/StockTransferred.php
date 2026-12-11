<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se transfirió stock entre dos ubicaciones (W-004/W-089): salió una cantidad del origen y entró en el
 * destino, inter-bin o inter-nodo, con doble asiento en el ledger. Hoy sin consumidor (cae al dispatcher por
 * defecto del outbox); abre el enganche con la sincronización a SAP (W-080) sin cambiar nada más.
 */
final readonly class StockTransferred extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $transferRef,
        public string $originLocationId,
        public string $originNodeId,
        public string $destinationLocationId,
        public string $destinationNodeId,
        public string $sku,
        public ?string $lot,
        public ?string $serial,
        public int $quantity,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.stock_transferred';
    }

    public function payload(): array
    {
        return [
            'transfer_ref' => $this->transferRef,
            'origin_location_id' => $this->originLocationId,
            'origin_node_id' => $this->originNodeId,
            'destination_location_id' => $this->destinationLocationId,
            'destination_node_id' => $this->destinationNodeId,
            'sku' => $this->sku,
            'lot' => $this->lot,
            'serial' => $this->serial,
            'quantity' => $this->quantity,
        ];
    }
}
