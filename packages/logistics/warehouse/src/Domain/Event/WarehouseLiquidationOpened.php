<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se abrió una liquidación de bodega que agrupa N reingresos valorizados de un nodo y período, con su valor
 * total ajustado (en centavos). Punto de partida del cierre contable de la bodega.
 */
final readonly class WarehouseLiquidationOpened extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $reference,
        public string $periodStart,
        public string $periodEnd,
        public int $itemCount,
        public int $totalValueCents,
        public string $currency,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.liquidation_opened';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'reference' => $this->reference,
            'period_start' => $this->periodStart,
            'period_end' => $this->periodEnd,
            'item_count' => $this->itemCount,
            'total_value_cents' => $this->totalValueCents,
            'currency' => $this->currency,
        ];
    }
}
