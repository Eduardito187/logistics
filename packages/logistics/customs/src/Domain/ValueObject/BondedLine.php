<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Línea de una entrada en depósito transitorio: un SKU, su cantidad y el costo unitario (en centavos).
 * Value object inmutable que vive DENTRO del agregado BondedEntry (se persiste como JSONB en la fila de
 * la entrada, no en tabla aparte).
 *
 * El SKU es el puente 1:1 con el catálogo (no es un UUID). El costo se guarda en centavos (int), nunca
 * float. `unitCostCents` es el valor FOB UNITARIO (base comercial): el FOB de la línea = unitCostCents ×
 * quantity. El peso (`weightGrams`, opcional) habilita el prorrateo del landed cost por peso; null = sin
 * peso declarado (se prorratea por valor CIF). Al nacionalizar, la cantidad pasa como `accepted` del evento
 * PIN y el costo NACIONALIZADO (landed cost) como `unit_cost_cents` del stock propio que crea inventory.
 */
final readonly class BondedLine
{
    private function __construct(
        public string $sku,
        public int $quantity,
        public int $unitCostCents,
        public ?int $weightGrams,
    ) {}

    public static function of(string $sku, int $quantity, int $unitCostCents, ?int $weightGrams = null): self
    {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            throw CustomsException::because('El SKU de la línea no puede estar vacío.');
        }
        if ($quantity <= 0) {
            throw CustomsException::because("La cantidad del SKU {$sku} debe ser mayor a cero.");
        }
        if ($unitCostCents < 0) {
            throw CustomsException::because("El costo unitario del SKU {$sku} no puede ser negativo.");
        }
        if ($weightGrams !== null && $weightGrams < 0) {
            throw CustomsException::because("El peso del SKU {$sku} no puede ser negativo.");
        }

        return new self($sku, $quantity, $unitCostCents, $weightGrams);
    }

    /**
     * Valor FOB de la línea (base comercial), en centavos: costo unitario × cantidad.
     */
    public function fobCents(): int
    {
        return $this->unitCostCents * $this->quantity;
    }

    /**
     * Reconstituye una línea desde su forma primitiva (columna JSONB). `weight_grams` es opcional
     * (retrocompatible: las entradas antiguas no lo traen).
     *
     * @param array{sku: string, quantity: int, unit_cost_cents: int, weight_grams?: int|null} $data
     */
    public static function fromArray(array $data): self
    {
        $weight = $data['weight_grams'] ?? null;

        return self::of(
            $data['sku'],
            (int) $data['quantity'],
            (int) $data['unit_cost_cents'],
            $weight !== null ? (int) $weight : null,
        );
    }

    /**
     * @return array{sku: string, quantity: int, unit_cost_cents: int, weight_grams: int|null}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'unit_cost_cents' => $this->unitCostCents,
            'weight_grams' => $this->weightGrams,
        ];
    }
}
