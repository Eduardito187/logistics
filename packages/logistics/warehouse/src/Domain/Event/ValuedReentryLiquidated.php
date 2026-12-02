<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Un reingreso valorizado fue consumido por una liquidación de bodega (pending → liquidated). Guarda a qué
 * liquidación quedó asociado para cerrar la trazabilidad valor → liquidación.
 */
final readonly class ValuedReentryLiquidated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $liquidationId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.valued_reentry_liquidated';
    }

    public function payload(): array
    {
        return [
            'liquidation_id' => $this->liquidationId,
        ];
    }
}
