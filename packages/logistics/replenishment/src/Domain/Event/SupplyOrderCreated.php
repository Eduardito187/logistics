<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se creó una orden de abastecimiento/reposición (nace en borrador, `draft`).
 */
final readonly class SupplyOrderCreated extends BaseDomainEvent
{
    /**
     * @param list<array{sku: string, quantity: int}> $lines
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $originNodeId,
        public string $destinationNodeId,
        public array $lines,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.supply_order_created';
    }

    public function payload(): array
    {
        return [
            'supply_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'origin_node_id' => $this->originNodeId,
            'destination_node_id' => $this->destinationNodeId,
            'lines' => $this->lines,
        ];
    }
}
