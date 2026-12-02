<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se registró un código de barras de producto (GTIN/EAN/SKU) apuntando a un SKU. Picking y recepción (3.3)
 * lo usan para validar por código de barras de producto, además de la etiqueta de bulto.
 */
final readonly class ProductBarcodeRegistered extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $barcode,
        public string $sku,
        public ?string $nodeId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.product_barcode_registered';
    }

    public function payload(): array
    {
        return [
            'barcode' => $this->barcode,
            'sku' => $this->sku,
            'node_id' => $this->nodeId,
        ];
    }
}
