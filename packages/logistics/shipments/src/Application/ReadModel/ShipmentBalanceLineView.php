<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Saldo «x de n» de un PRODUCTO dentro de un envío: cuántas unidades (bultos) de ese SKU se entregaron y
 * cuántas quedan pendientes de re-entrega. Derivado del estado por bulto (OLA 0.1).
 *
 * Regla de etiquetado del producto: SIEMPRE nombre + SKU (nunca "bulto", nunca vacío); por eso ambos campos
 * viajan juntos y se exponen juntos.
 */
final readonly class ShipmentBalanceLineView
{
    public function __construct(
        public string $sku,
        public string $productName,
        public int $total,
        public int $delivered,
        public int $pending,
    ) {}

    /**
     * @return array{sku: string, product_name: string, total: int, delivered: int, pending: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'product_name' => $this->productName,
            'total' => $this->total,
            'delivered' => $this->delivered,
            'pending' => $this->pending,
        ];
    }
}
