<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RegisterProductBarcode;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de registrar (o actualizar) el mapeo de un código de barras de producto a un SKU. Si el código
 * ya existe, reapunta su SKU; si no, lo da de alta. El `nodeId` es opcional (mapeo global o por nodo).
 */
final readonly class RegisterProductBarcode implements Command
{
    public function __construct(
        public string $barcode,
        public string $sku,
        public ?string $nodeId = null,
    ) {}
}
