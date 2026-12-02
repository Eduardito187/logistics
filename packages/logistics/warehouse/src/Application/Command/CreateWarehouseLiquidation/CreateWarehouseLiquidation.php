<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de abrir una liquidación de bodega para un nodo y período: agrupa (consume) los reingresos
 * valorizados PENDIENTES de ese nodo cuyo reingreso cae en el rango de fechas (`Y-m-d` inclusivas) y suma su
 * valor ajustado.
 */
final readonly class CreateWarehouseLiquidation implements Command
{
    public function __construct(
        public string $nodeId,
        public string $reference,
        public string $periodStart,
        public string $periodEnd,
    ) {}
}
