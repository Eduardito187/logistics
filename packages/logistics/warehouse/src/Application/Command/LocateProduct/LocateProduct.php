<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\LocateProduct;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de asignar un producto (SKU) a una ubicación con una cantidad inicial (puede ser 0).
 */
final readonly class LocateProduct implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity = 0,
    ) {}
}
