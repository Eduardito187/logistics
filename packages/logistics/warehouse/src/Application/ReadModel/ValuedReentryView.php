<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Un reingreso valorizado en forma primitiva (detalle de una liquidación). Importes en centavos enteros.
 */
final readonly class ValuedReentryView
{
    public function __construct(
        public string $id,
        public string $sku,
        public int $quantity,
        public string $conditionCode,
        public int $factorBasisPoints,
        public int $baseValueCents,
        public int $adjustedValueCents,
        public string $currency,
        public string $sourceType,
        public string $sourceReference,
    ) {}

    /**
     * @param array{id: string, sku: string, quantity: int, condition_code: string, factor_bp: int, base_value_cents: int, adjusted_value_cents: int, currency: string, source_type: string, source_reference: string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['sku'],
            $row['quantity'],
            $row['condition_code'],
            $row['factor_bp'],
            $row['base_value_cents'],
            $row['adjusted_value_cents'],
            $row['currency'],
            $row['source_type'],
            $row['source_reference'],
        );
    }

    /**
     * @return array{id: string, sku: string, quantity: int, condition_code: string, factor_bp: int, base_value_cents: int, adjusted_value_cents: int, currency: string, source_type: string, source_reference: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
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
