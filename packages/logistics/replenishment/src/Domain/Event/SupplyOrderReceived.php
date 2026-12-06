<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La mercadería de la orden de abastecimiento llegó al nodo destino (terminal).
 */
final readonly class SupplyOrderReceived extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $destinationNodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.supply_order_received';
    }

    public function payload(): array
    {
        return [
            'supply_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'destination_node_id' => $this->destinationNodeId,
        ];
    }
}
