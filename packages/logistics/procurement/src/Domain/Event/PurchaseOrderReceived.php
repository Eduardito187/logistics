<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se recibió mercadería contra una orden de compra (total o parcial). Evento PIN: lo consume `inventory`
 * por el outbox para crear stock PROPIO (ADR 017: owned ⇒ sin dueño, `owner_party_id` null).
 *
 * El payload lleva SOLO las líneas aceptadas en ESTA recepción, con su `unit_cost_cents` tomado de la
 * línea de la orden. `goods_receipt_ref` = número humano de la orden. `expires_at` de cada línea es null
 * si no se indicó. El contrato debe mantenerse EXACTO (ver CLAUDE.md / brief de procurement).
 */
final readonly class PurchaseOrderReceived extends BaseDomainEvent
{
    /**
     * @param list<array{sku: string, accepted: int, unit_cost_cents: int, expires_at: ?string}> $lines
     */
    public function __construct(
        string $aggregateId,
        public string $number,
        public string $supplierId,
        public string $warehouseId,
        public string $currency,
        public array $lines,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.purchase_order_received';
    }

    public function payload(): array
    {
        return [
            'purchase_order_id' => $this->aggregateId,
            'number' => $this->number,
            'supplier_id' => $this->supplierId,
            'warehouse_id' => $this->warehouseId,
            // Compra PROPIA: siempre owned y sin dueño de party (ADR 017).
            'fulfillment_mode' => 'owned',
            'owner_party_id' => null,
            'currency' => $this->currency,
            // El acuse de recepción se identifica por el número humano de la orden.
            'goods_receipt_ref' => $this->number,
            'lines' => $this->lines,
        ];
    }
}
