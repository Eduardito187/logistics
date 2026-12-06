<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\Event;

use Commerce\Catalog\Domain\ValueObject\Barcode;
use Commerce\Catalog\Domain\ValueObject\Barcodes;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Cambió el juego de códigos de barras de fábrica (GTIN) de un producto (F4.1). El payload lleva el SKU
 * canónico y la lista completa de códigos, para que el warehouse (recepción/picking por escaneo) proyecte
 * sin volver a consultar el catálogo.
 *
 * Contrato PIN: en cada código el `sku` SIEMPRE viaja concreto. Si el VO Barcode tiene sku null (= canónico)
 * se rellena con el `canonical_sku` del producto, porque el warehouse necesita un SKU concreto por código.
 */
final readonly class ProductBarcodesChanged extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $canonicalSku,
        public Barcodes $barcodes,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'catalog.product_barcodes_changed';
    }

    public function payload(): array
    {
        return [
            'canonical_sku' => $this->canonicalSku,
            'barcodes' => array_map(
                fn (Barcode $barcode): array => [
                    'gtin' => $barcode->gtin->value,
                    'pack_level' => $barcode->packLevel->value,
                    // PIN: nunca sku null en el payload; null = SKU canónico del producto.
                    'sku' => $barcode->sku ?? $this->canonicalSku,
                ],
                $this->barcodes->all(),
            ),
        ];
    }
}
