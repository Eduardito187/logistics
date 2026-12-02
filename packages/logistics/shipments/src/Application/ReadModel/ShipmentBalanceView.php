<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Saldo «x de n» (backorder) de un ENVÍO: entregado vs pendiente por SKU/bulto, con el total del envío.
 * Es el cimiento de la vista «pendiente de entregas de x o n» por pedido y por cuenta B2B (OLA 4.5),
 * derivado del estado por bulto (OLA 0.1): total = bultos del envío; entregado = bultos ya entregados.
 */
final readonly class ShipmentBalanceView
{
    /**
     * @param list<ShipmentBalanceLineView> $lines
     */
    public function __construct(
        public string $shipmentId,
        public string $orderReference,
        public string $status,
        public int $totalUnits,
        public int $deliveredUnits,
        public int $pendingUnits,
        public array $lines,
    ) {}

    /** ¿Queda saldo pendiente de re-entrega? */
    public function hasPending(): bool
    {
        return $this->pendingUnits > 0;
    }

    /**
     * @return array{shipment_id: string, order_reference: string, status: string, total_units: int, delivered_units: int, pending_units: int, lines: list<array{sku: string, product_name: string, total: int, delivered: int, pending: int}>}
     */
    public function toArray(): array
    {
        return [
            'shipment_id' => $this->shipmentId,
            'order_reference' => $this->orderReference,
            'status' => $this->status,
            'total_units' => $this->totalUnits,
            'delivered_units' => $this->deliveredUnits,
            'pending_units' => $this->pendingUnits,
            'lines' => array_map(static fn (ShipmentBalanceLineView $line): array => $line->toArray(), $this->lines),
        ];
    }
}
