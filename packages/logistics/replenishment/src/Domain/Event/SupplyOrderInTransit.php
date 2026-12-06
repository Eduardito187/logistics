<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La mercadería de la orden de abastecimiento salió del origen y va en tránsito al destino.
 */
final readonly class SupplyOrderInTransit extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.supply_order_in_transit';
    }

    public function payload(): array
    {
        return [
            'supply_order_id' => $this->aggregateId,
            'reference' => $this->reference,
        ];
    }
}
