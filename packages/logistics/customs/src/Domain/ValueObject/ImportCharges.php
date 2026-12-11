<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;

/**
 * Gastos de CABECERA de una importación, en centavos (enteros). Se prorratean sobre las líneas para armar
 * el costo nacionalizado (landed cost):
 *
 * - `freightCents`:   flete internacional (entra al CIF).
 * - `insuranceCents`: seguro internacional (entra al CIF).
 * - `clearanceCents`: gastos de despacho aduanero (NO entra al CIF; se suma al landed cost).
 * - `storageCents`:   almacenaje en depósito (NO entra al CIF; se suma al landed cost).
 *
 * Value object inmutable que vive en el agregado {@see BondedEntry}. Con cada campo
 * en cero = entrada sin gastos (retrocompatible: el landed cost cae al FOB, igual que antes de esta ola).
 */
final readonly class ImportCharges
{
    private function __construct(
        public int $freightCents,
        public int $insuranceCents,
        public int $clearanceCents,
        public int $storageCents,
    ) {}

    public static function of(
        int $freightCents = 0,
        int $insuranceCents = 0,
        int $clearanceCents = 0,
        int $storageCents = 0,
    ): self {
        foreach ([
            'flete' => $freightCents,
            'seguro' => $insuranceCents,
            'despacho' => $clearanceCents,
            'almacenaje' => $storageCents,
        ] as $name => $value) {
            if ($value < 0) {
                throw CustomsException::because("El gasto de {$name} no puede ser negativo.");
            }
        }

        return new self($freightCents, $insuranceCents, $clearanceCents, $storageCents);
    }

    public static function zero(): self
    {
        return new self(0, 0, 0, 0);
    }

    /**
     * Gastos que entran a la base CIF (flete + seguro).
     */
    public function cifChargesCents(): int
    {
        return $this->freightCents + $this->insuranceCents;
    }

    /**
     * Gastos que NO entran al CIF pero sí al landed cost (despacho + almacenaje).
     */
    public function nonCifChargesCents(): int
    {
        return $this->clearanceCents + $this->storageCents;
    }

    /**
     * @param array{freight_cents?: int|null, insurance_cents?: int|null, clearance_cents?: int|null, storage_cents?: int|null} $data
     */
    public static function fromArray(array $data): self
    {
        return self::of(
            (int) ($data['freight_cents'] ?? 0),
            (int) ($data['insurance_cents'] ?? 0),
            (int) ($data['clearance_cents'] ?? 0),
            (int) ($data['storage_cents'] ?? 0),
        );
    }

    /**
     * @return array{freight_cents: int, insurance_cents: int, clearance_cents: int, storage_cents: int}
     */
    public function toArray(): array
    {
        return [
            'freight_cents' => $this->freightCents,
            'insurance_cents' => $this->insuranceCents,
            'clearance_cents' => $this->clearanceCents,
            'storage_cents' => $this->storageCents,
        ];
    }
}
