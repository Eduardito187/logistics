<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se cerró una orden de compra: la recepción se da por terminada.
 */
final readonly class PurchaseOrderClosed extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $number,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.purchase_order_closed';
    }

    public function payload(): array
    {
        return [
            'number' => $this->number,
        ];
    }
}
