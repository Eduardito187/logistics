<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se aprobó una orden de compra: queda lista para recibir mercadería.
 */
final readonly class PurchaseOrderApproved extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $number,
        public string $supplierId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.purchase_order_approved';
    }

    public function payload(): array
    {
        return [
            'number' => $this->number,
            'supplier_id' => $this->supplierId,
        ];
    }
}
