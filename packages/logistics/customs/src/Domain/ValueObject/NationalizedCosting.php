<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;

/**
 * Costeo NACIONALIZADO completo de una entrada: el desglose por línea ({@see NationalizedLineCost}) más los
 * totales de cabecera. Lo produce el servicio de dominio {@see ImportLandedCostCalculator}
 * y lo consume el agregado al nacionalizar para armar el evento PIN con el costo correcto por línea.
 *
 * Value object inmutable y PURO. Indexa las líneas por SKU para que el agregado resuelva el costo de cada
 * una al emitir el evento.
 */
final readonly class NationalizedCosting
{
    /**
     * @param array<string, NationalizedLineCost> $linesBySku
     */
    private function __construct(
        private array $linesBySku,
    ) {}

    /**
     * @param list<NationalizedLineCost> $lines
     */
    public static function fromLines(array $lines): self
    {
        $bySku = [];
        foreach ($lines as $line) {
            $bySku[$line->sku] = $line;
        }

        return new self($bySku);
    }

    public function forSku(string $sku): NationalizedLineCost
    {
        if (!isset($this->linesBySku[$sku])) {
            throw CustomsException::because("No hay costeo nacionalizado para el SKU {$sku}.");
        }

        return $this->linesBySku[$sku];
    }

    /**
     * @return list<NationalizedLineCost>
     */
    public function lines(): array
    {
        return array_values($this->linesBySku);
    }

    public function totalLandedCents(): int
    {
        $total = 0;
        foreach ($this->linesBySku as $line) {
            $total += $line->landedTotalCents;
        }

        return $total;
    }

    public function totalCifCents(): int
    {
        $total = 0;
        foreach ($this->linesBySku as $line) {
            $total += $line->cifCents;
        }

        return $total;
    }

    public function totalTaxesCents(): int
    {
        $total = 0;
        foreach ($this->linesBySku as $line) {
            $total += $line->gaCents + $line->iceCents + $line->ivaCents;
        }

        return $total;
    }
}
