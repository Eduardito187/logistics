<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Condición + valor de un activo devuelto o reparado (5.2). Modela el núcleo de la valorización fraccional:
 * una CONDICIÓN (código configurable, p. ej. `repaired`), su FACTOR y el VALOR AJUSTADO resultante
 * (`valor_base × factor`). Value object inmutable.
 *
 * Ejemplo del roadmap: un teléfono reparado con factor 0.5 y valor base 200.00 → valor ajustado 100.00. El
 * valor ajustado NO se recibe de afuera: se deriva siempre del base y el factor, para que no pueda mentir.
 */
final readonly class AssetValuation
{
    private function __construct(
        public string $conditionCode,
        public ValuationFactor $factor,
        public Money $baseValue,
        public Money $adjustedValue,
    ) {}

    public static function of(string $conditionCode, ValuationFactor $factor, Money $baseValue): self
    {
        $conditionCode = trim($conditionCode);
        if ($conditionCode === '') {
            throw WarehouseException::because('La condición del activo no puede estar vacía.');
        }

        return new self($conditionCode, $factor, $baseValue, $factor->applyTo($baseValue));
    }

    /**
     * @return array{condition_code: string, factor_bp: int, base_value_cents: int, adjusted_value_cents: int, currency: string}
     */
    public function toArray(): array
    {
        return [
            'condition_code' => $this->conditionCode,
            'factor_bp' => $this->factor->basisPoints,
            'base_value_cents' => $this->baseValue->cents,
            'adjusted_value_cents' => $this->adjustedValue->cents,
            'currency' => $this->baseValue->currency,
        ];
    }
}
