<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ResolveBarcode;

use Logistics\Shared\Application\Query\Query;

/**
 * Resuelve un código de barras de producto escaneado (GTIN/EAN/SKU) a su SKU. Lo consume picking/recepción
 * (3.2/3.3) para validar el escaneo del código de barras del producto.
 */
final readonly class ResolveBarcode implements Query
{
    public function __construct(
        public string $barcode,
    ) {}
}
