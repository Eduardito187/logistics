<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListCollectionOrders;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista órdenes de recojo multi-origen, con filtros opcionales por estado y nodo de consolidación.
 */
final readonly class ListCollectionOrders implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?string $consolidationNodeId = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
