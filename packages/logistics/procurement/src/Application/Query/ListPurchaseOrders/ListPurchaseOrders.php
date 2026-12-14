<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListPurchaseOrders;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista órdenes de compra, con filtros opcionales por estado y/o proveedor.
 */
final readonly class ListPurchaseOrders implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?string $supplierId = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
