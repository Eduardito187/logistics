<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se creó una orden de compra (en borrador).
 */
final readonly class PurchaseOrderCreated extends BaseDomainEvent
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int}> $lines
     */
    public function __construct(
        string $aggregateId,
        public string $number,
        public string $supplierId,
        public string $currency,
        public string $incoterm,
        public array $lines,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.purchase_order_created';
    }

    public function payload(): array
    {
        return [
            'number' => $this->number,
            'supplier_id' => $this->supplierId,
            'currency' => $this->currency,
            'incoterm' => $this->incoterm,
            'lines' => $this->lines,
        ];
    }
}
