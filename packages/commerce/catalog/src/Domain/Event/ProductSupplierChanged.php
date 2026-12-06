<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Cambió la referencia de proveedor de un producto (F4.2). El payload lleva el SKU canónico y el código y
 * nombre del proveedor (ambos opcionales), para que los consumidores (sourcing/compras aguas abajo)
 * proyecten sin volver a consultar el catálogo.
 */
final readonly class ProductSupplierChanged extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $canonicalSku,
        public ?string $supplierCode,
        public ?string $supplierName,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'catalog.product_supplier_changed';
    }

    public function payload(): array
    {
        return [
            'canonical_sku' => $this->canonicalSku,
            'supplier_code' => $this->supplierCode,
            'supplier_name' => $this->supplierName,
        ];
    }
}
