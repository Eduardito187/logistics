<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Un activo devuelto/reparado reingresó a bodega con su valor ajustado (5.2). Lleva la condición, el factor
 * y los importes (base y ajustado) en centavos, además del origen que lo generó (orden de servicio o
 * devolución) para la trazabilidad de la liquidación.
 */
final readonly class ValuedReentryRecorded extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $sku,
        public int $quantity,
        public string $conditionCode,
        public int $factorBasisPoints,
        public int $baseValueCents,
        public int $adjustedValueCents,
        public string $currency,
        public string $sourceType,
        public string $sourceReference,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.valued_reentry_recorded';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'condition_code' => $this->conditionCode,
            'factor_bp' => $this->factorBasisPoints,
            'base_value_cents' => $this->baseValueCents,
            'adjusted_value_cents' => $this->adjustedValueCents,
            'currency' => $this->currency,
            'source_type' => $this->sourceType,
            'source_reference' => $this->sourceReference,
        ];
    }
}
