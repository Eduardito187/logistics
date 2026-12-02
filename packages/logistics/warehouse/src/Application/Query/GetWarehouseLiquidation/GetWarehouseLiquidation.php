<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLiquidation;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el detalle de una liquidación de bodega (cabecera + reingresos consumidos).
 */
final readonly class GetWarehouseLiquidation implements Query
{
    public function __construct(
        public string $liquidationId,
    ) {}
}
