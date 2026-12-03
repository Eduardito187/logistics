<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\GetSupplier;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide un proveedor por su id.
 */
final readonly class GetSupplier implements Query
{
    public function __construct(
        public string $supplierId,
    ) {}
}
