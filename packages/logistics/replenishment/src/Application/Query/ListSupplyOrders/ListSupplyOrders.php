<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListSupplyOrders;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista órdenes de abastecimiento, con filtros opcionales por estado y nodo de origen.
 */
final readonly class ListSupplyOrders implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?string $originNodeId = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
