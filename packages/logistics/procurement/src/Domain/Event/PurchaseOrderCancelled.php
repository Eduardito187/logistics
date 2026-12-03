<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se canceló una orden de compra (solo era posible sin recepción previa).
 */
final readonly class PurchaseOrderCancelled extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $number,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.purchase_order_cancelled';
    }

    public function payload(): array
    {
        return [
            'number' => $this->number,
        ];
    }
}
