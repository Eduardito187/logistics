<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListWarehouseLiquidations;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide las liquidaciones de bodega, opcionalmente acotadas a un nodo, paginadas.
 */
final readonly class ListWarehouseLiquidations implements Query
{
    public function __construct(
        public ?string $nodeId = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
