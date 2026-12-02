<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Una liquidación de bodega se confirmó (cierre contable). Terminal.
 */
final readonly class WarehouseLiquidationConfirmed extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $confirmedAt,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.liquidation_confirmed';
    }

    public function payload(): array
    {
        return [
            'confirmed_at' => $this->confirmedAt,
        ];
    }
}
