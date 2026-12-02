<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationInventory;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el inventario de una ubicación: los SKUs ubicados ahí con su cantidad.
 */
final readonly class GetLocationInventory implements Query
{
    public function __construct(
        public string $locationId,
    ) {}
}
