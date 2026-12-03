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
 * float. Al nacionalizar, la cantidad de la línea pasa como `accepted` del evento PIN y el costo como
 * `unit_cost_cents` del stock propio que crea inventory.
 */
final readonly class BondedLine
{
    private function __construct(
        public string $sku,
        public int $quantity,
        public int $unitCostCents,
    ) {}

    public static function of(string $sku, int $quantity, int $unitCostCents): self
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

        return new self($sku, $quantity, $unitCostCents);
    }

    /**
     * Reconstituye una línea desde su forma primitiva (columna JSONB).
     *
     * @param array{sku: string, quantity: int, unit_cost_cents: int} $data
     */
    public static function fromArray(array $data): self
    {
        return self::of(
            $data['sku'],
            (int) $data['quantity'],
            (int) $data['unit_cost_cents'],
        );
    }

    /**
     * @return array{sku: string, quantity: int, unit_cost_cents: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'unit_cost_cents' => $this->unitCostCents,
        ];
    }
}
