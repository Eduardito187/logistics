<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Activo reparado/devuelto que una orden de servicio arrastra al resolverse (5.2): qué producto (SKU),
 * cuánto, su valor BASE en centavos enteros (nunca float), su condición y a qué nodo de bodega reingresa.
 *
 * Es el enganche de la valorización fraccional: service NO calcula el factor ni el valor ajustado (eso vive
 * en warehouse, dueño del catálogo configurable); solo emite estos hechos primitivos en el evento
 * `service.service_order_resolved` para que el reactor de warehouse los valorice y reingrese. La condición
 * es OPCIONAL: si no viene, warehouse la deriva por el tipo de orden (reparación → `repaired`).
 */
final readonly class ResolvedAsset
{
    private function __construct(
        public string $sku,
        public int $quantity,
        public int $baseValueCents,
        public string $nodeId,
        public ?string $conditionCode,
        public string $currency,
    ) {}

    public static function of(
        string $sku,
        int $quantity,
        int $baseValueCents,
        string $nodeId,
        ?string $conditionCode = null,
        string $currency = 'BOB',
    ): self {
        $sku = trim($sku);
        if ($sku === '') {
            throw ServiceException::because('El activo resuelto requiere un SKU.');
        }
        if ($quantity <= 0) {
            throw ServiceException::because("La cantidad del activo resuelto debe ser positiva: {$quantity}.");
        }
        if ($baseValueCents < 0) {
            throw ServiceException::because("El valor base del activo no puede ser negativo: {$baseValueCents}.");
        }
        $nodeId = trim($nodeId);
        if ($nodeId === '') {
            throw ServiceException::because('El activo resuelto requiere el nodo de bodega de reingreso.');
        }
        $conditionCode = $conditionCode !== null ? trim($conditionCode) : null;
        if ($conditionCode === '') {
            $conditionCode = null;
        }
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw ServiceException::because("La moneda debe ser un código ISO 4217 de 3 letras: '{$currency}'.");
        }

        return new self($sku, $quantity, $baseValueCents, $nodeId, $conditionCode, $currency);
    }

    /**
     * Forma primitiva para el payload del evento (bloque `restock`).
     *
     * @return array{sku: string, quantity: int, base_value_cents: int, node_id: string, condition: ?string, currency: string}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'base_value_cents' => $this->baseValueCents,
            'node_id' => $this->nodeId,
            'condition' => $this->conditionCode,
            'currency' => $this->currency,
        ];
    }
}
