<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;

/**
 * Línea de una orden de abastecimiento/reposición: un SKU y su cantidad a mover. Value object inmutable
 * que vive DENTRO del agregado SupplyOrder (se persiste como JSONB en la fila de la orden, no en tabla
 * aparte).
 *
 * El SKU es el puente 1:1 con el catálogo (no es un UUID). La cantidad debe ser mayor a cero.
 */
final readonly class SupplyLine
{
    private function __construct(
        public string $sku,
        public int $quantity,
    ) {}

    public static function of(string $sku, int $quantity): self
    {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            throw ReplenishmentException::because('El SKU de la línea no puede estar vacío.');
        }
        if ($quantity <= 0) {
            throw ReplenishmentException::because("La cantidad del SKU {$sku} debe ser mayor a cero.");
        }

        return new self($sku, $quantity);
    }

    /**
     * Reconstituye una línea desde su forma primitiva (columna JSONB).
     *
     * @param array{sku: string, quantity: int} $data
     */
    public static function fromArray(array $data): self
    {
        return self::of((string) $data['sku'], (int) $data['quantity']);
    }

    /**
     * @return array{sku: string, quantity: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
        ];
    }
}
