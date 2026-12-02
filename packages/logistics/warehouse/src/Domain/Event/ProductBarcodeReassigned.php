<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Un código de barras ya registrado se reasignó a otro SKU (corrección de un mapeo mal cargado). Guarda el
 * SKU anterior y el nuevo para auditoría aguas abajo.
 */
final readonly class ProductBarcodeReassigned extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $barcode,
        public string $previousSku,
        public string $sku,
        public ?string $nodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.product_barcode_reassigned';
    }

    public function payload(): array
    {
        return [
            'barcode' => $this->barcode,
            'previous_sku' => $this->previousSku,
            'sku' => $this->sku,
            'node_id' => $this->nodeId,
        ];
    }
}
