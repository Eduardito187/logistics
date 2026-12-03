<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductBarcodes;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de definir (reemplazar) los códigos de barras de fábrica de un producto (F4.1).
 *
 * El producto se identifica por su id (admin) o por su SKU canónico (Magento/integraciones); si vienen
 * ambos, manda el id. Semántica PUT: la lista enviada reemplaza a la anterior (una lista vacía deja el
 * producto sin códigos). Cada ítem es `{gtin, pack_level, sku?}`; el `gtin` se valida estricto (dígito verificador).
 */
final readonly class SetProductBarcodes implements Command
{
    /**
     * @param list<array{gtin: string, pack_level: string, sku?: ?string}> $barcodes
     */
    public function __construct(
        public ?string $productId = null,
        public ?string $sku = null,
        public array $barcodes = [],
    ) {}
}
