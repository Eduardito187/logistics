<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Un producto (SKU) quedó asignado a una ubicación, con su cantidad inicial. Alta del inventario de ese
 * SKU en esa ubicación; 3.2 (picking) lo usa para saber de dónde recoger.
 */
final readonly class ProductLocated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $locationId,
        public string $nodeId,
        public string $sku,
        public int $quantity,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.product_located';
    }

    public function payload(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
        ];
    }
}
