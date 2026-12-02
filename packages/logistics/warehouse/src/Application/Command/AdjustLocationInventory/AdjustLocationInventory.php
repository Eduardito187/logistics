<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\AdjustLocationInventory;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de ajustar la cantidad de un SKU en una ubicación en `delta` (positivo o negativo), con motivo.
 * Identifica el inventario por su clave natural (ubicación + SKU).
 */
final readonly class AdjustLocationInventory implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $delta,
        public string $reason,
    ) {}
}
