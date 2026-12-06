<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La orden de recojo multi-origen se anuló (sin completar), con un motivo (terminal).
 */
final readonly class CollectionOrderCancelled extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $reason,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.collection_order_cancelled';
    }

    public function payload(): array
    {
        return [
            'collection_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'reason' => $this->reason,
        ];
    }
}
