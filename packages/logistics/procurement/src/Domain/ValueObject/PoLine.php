<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\ValueObject;

use Logistics\Procurement\Domain\Exception\ProcurementException;

/**
 * Línea de una orden de compra: un SKU, su cantidad ordenada, el costo unitario pactado y cuánto se ha
 * recibido hasta ahora. Value object inmutable que vive DENTRO del agregado PurchaseOrder (se persiste
 * como JSONB en la fila de la orden, no en tabla aparte).
 *
 * El SKU es el puente 1:1 con el catálogo (no es un UUID). El costo se guarda en centavos (int), nunca
 * float. `receivedQuantity` avanza con cada recepción y nunca supera `quantity`.
 */
final readonly class PoLine
{
    private function __construct(
        public string $sku,
        public int $quantity,
        public int $unitCostCents,
        public int $receivedQuantity,
    ) {}

    public static function of(string $sku, int $quantity, int $unitCostCents, int $receivedQuantity = 0): self
    {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            throw ProcurementException::because('El SKU de la línea no puede estar vacío.');
        }
        if ($quantity <= 0) {
            throw ProcurementException::because("La cantidad ordenada del SKU {$sku} debe ser mayor a cero.");
        }
        if ($unitCostCents < 0) {
            throw ProcurementException::because("El costo unitario del SKU {$sku} no puede ser negativo.");
        }
        if ($receivedQuantity < 0) {
            throw ProcurementException::because("La cantidad recibida del SKU {$sku} no puede ser negativa.");
        }
        if ($receivedQuantity > $quantity) {
            throw ProcurementException::because(
                "La cantidad recibida del SKU {$sku} no puede superar la ordenada.",
            );
        }

        return new self($sku, $quantity, $unitCostCents, $receivedQuantity);
    }

    /**
     * Reconstituye una línea desde su forma primitiva (columna JSONB).
     *
     * @param array{sku: string, quantity: int, unit_cost_cents: int, received_quantity?: int} $data
     */
    public static function fromArray(array $data): self
    {
        return self::of(
            $data['sku'],
            (int) $data['quantity'],
            (int) $data['unit_cost_cents'],
            (int) ($data['received_quantity'] ?? 0),
        );
    }

    /**
     * Devuelve una copia de la línea con `accepted` unidades más recibidas. Lanza si excede lo ordenado.
     */
    public function receive(int $accepted): self
    {
        if ($accepted <= 0) {
            throw ProcurementException::because(
                "La cantidad recibida del SKU {$this->sku} debe ser mayor a cero.",
            );
        }
        $total = $this->receivedQuantity + $accepted;
        if ($total > $this->quantity) {
            throw ProcurementException::because(
                "La recepción del SKU {$this->sku} ({$total}) supera la cantidad ordenada ({$this->quantity}).",
            );
        }

        return new self($this->sku, $this->quantity, $this->unitCostCents, $total);
    }

    /**
     * Cantidad pendiente de recibir.
     */
    public function outstanding(): int
    {
        return $this->quantity - $this->receivedQuantity;
    }

    public function isFullyReceived(): bool
    {
        return $this->receivedQuantity >= $this->quantity;
    }

    /**
     * @return array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'unit_cost_cents' => $this->unitCostCents,
            'received_quantity' => $this->receivedQuantity,
        ];
    }
}
