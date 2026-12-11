<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se recibió mercadería contra una orden de compra de IMPORTACIÓN (total o parcial). A diferencia de
 * {@see PurchaseOrderReceived}, este evento NO crea stock en inventory: la mercadería importada entra
 * primero a un depósito transitorio aduanero (bonded) y recién se vuelve stock PROPIO cuando `customs`
 * la NACIONALIZA (`customs.goods_nationalized`). Así hay UN solo camino de creación de stock para
 * importados y se elimina el doble conteo (I-040/I-082).
 *
 * Lo consume `customs` por el outbox para ABRIR/alimentar la entrada bonded ligada a esta OC (I-081); el
 * vínculo explícito es el `purchase_order_id` (UUID), más fuerte que el número humano. `goods_receipt_ref`
 * = número humano de la OC. El `warehouse_id` es el depósito/almacén de recepción de la importación.
 */
final readonly class ImportGoodsReceived extends BaseDomainEvent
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
        public string $incoterm,
        public array $lines,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.import_goods_received';
    }

    public function payload(): array
    {
        return [
            'purchase_order_id' => $this->aggregateId,
            'number' => $this->number,
            'supplier_id' => $this->supplierId,
            'warehouse_id' => $this->warehouseId,
            'currency' => $this->currency,
            'incoterm' => $this->incoterm,
            // Puente humano a la compra (igual que el PIN de compra); el vínculo fuerte es purchase_order_id.
            'goods_receipt_ref' => $this->number,
            'lines' => $this->lines,
        ];
    }
}
