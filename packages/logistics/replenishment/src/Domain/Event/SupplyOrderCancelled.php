<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La orden de abastecimiento se anuló (sin recibir), con un motivo (terminal).
 */
final readonly class SupplyOrderCancelled extends BaseDomainEvent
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
        return 'replenishment.supply_order_cancelled';
    }

    public function payload(): array
    {
        return [
            'supply_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'reason' => $this->reason,
        ];
    }
}
