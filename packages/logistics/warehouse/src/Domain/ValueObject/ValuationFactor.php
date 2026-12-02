<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Factor de valorización fraccional en PUNTOS BÁSICOS (10000 = 1.0 = 100%). Entero, nunca float: así el
 * catálogo configurable (repaired=5000 → 0.5, returned_good=8000 → 0.8, scrap=0 → 0.0) se guarda y compara
 * sin error de redondeo. Acotado a [0, 10000]: un activo reingresado nunca vale MÁS que su valor base.
 */
final readonly class ValuationFactor
{
    public const int FULL = 10000;

    private function __construct(public int $basisPoints) {}

    public static function ofBasisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0 || $basisPoints > self::FULL) {
            throw WarehouseException::because(
                "El factor de valorización debe estar entre 0 y 10000 puntos básicos: {$basisPoints}.",
            );
        }

        return new self($basisPoints);
    }

    /**
     * Aplica el factor a un importe base y devuelve el valor ajustado (`base × factor`).
     */
    public function applyTo(Money $base): Money
    {
        return $base->multiplyByBasisPoints($this->basisPoints);
    }

    /**
     * Representación legible del factor como ratio, p. ej. "0.50" (para el admin, nunca puntos básicos).
     */
    public function asRatio(): string
    {
        return number_format($this->basisPoints / self::FULL, 2, '.', '');
    }

    public function equals(self $other): bool
    {
        return $this->basisPoints === $other->basisPoints;
    }
}
