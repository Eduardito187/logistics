<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La orden de recojo multi-origen se completó: se recogió en todos los orígenes y se consolidó (terminal).
 */
final readonly class CollectionOrderCompleted extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $consolidationNodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.collection_order_completed';
    }

    public function payload(): array
    {
        return [
            'collection_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'consolidation_node_id' => $this->consolidationNodeId,
        ];
    }
}
