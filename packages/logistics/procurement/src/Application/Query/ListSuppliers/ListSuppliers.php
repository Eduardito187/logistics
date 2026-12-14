<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\ListSuppliers;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista proveedores, con filtro opcional por estado.
 */
final readonly class ListSuppliers implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
