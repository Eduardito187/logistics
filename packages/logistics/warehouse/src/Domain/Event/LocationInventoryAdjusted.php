<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se ajustó la cantidad de un SKU en una ubicación en `delta` (positivo o negativo), con un motivo. Un
 * asiento del ledger de inventario por ubicación.
 */
final readonly class LocationInventoryAdjusted extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $locationId,
        public string $nodeId,
        public string $sku,
        public int $delta,
        public int $quantityAfter,
        public string $reason,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.location_inventory_adjusted';
    }

    public function payload(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'sku' => $this->sku,
            'delta' => $this->delta,
            'quantity_after' => $this->quantityAfter,
            'reason' => $this->reason,
        ];
    }
}
