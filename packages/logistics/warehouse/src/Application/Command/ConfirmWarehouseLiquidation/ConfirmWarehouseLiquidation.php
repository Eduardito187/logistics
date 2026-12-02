<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de confirmar (cerrar contablemente) una liquidación de bodega abierta.
 */
final readonly class ConfirmWarehouseLiquidation implements Command
{
    public function __construct(
        public string $liquidationId,
    ) {}
}
