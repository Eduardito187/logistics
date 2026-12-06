<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\GetSupplyOrder;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide una orden de abastecimiento por su id.
 */
final readonly class GetSupplyOrder implements Query
{
    public function __construct(
        public string $supplyOrderId,
    ) {}
}
