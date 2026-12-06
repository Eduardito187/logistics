<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se creó una orden de recojo multi-origen (nace en borrador, `draft`).
 */
final readonly class CollectionOrderCreated extends BaseDomainEvent
{
    /**
     * @param list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}> $pickups
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public array $pickups,
        public string $consolidationNodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.collection_order_created';
    }

    public function payload(): array
    {
        return [
            'collection_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'pickups' => $this->pickups,
            'consolidation_node_id' => $this->consolidationNodeId,
        ];
    }
}
