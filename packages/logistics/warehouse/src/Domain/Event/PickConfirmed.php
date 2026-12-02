<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se confirmó un pick: la cantidad reservada dejó físicamente la ubicación. Baja `reserved` y baja la
 * cantidad vigente (se asienta el movimiento negativo en el ledger con motivo 'pick').
 */
final readonly class PickConfirmed extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $locationId,
        public string $nodeId,
        public string $sku,
        public int $quantity,
        public int $quantityAfter,
        public int $reservedAfter,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.pick_confirmed';
    }

    public function payload(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'quantity_after' => $this->quantityAfter,
            'reserved_after' => $this->reservedAfter,
        ];
    }
}
