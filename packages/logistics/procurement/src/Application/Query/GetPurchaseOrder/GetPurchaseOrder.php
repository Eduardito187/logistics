<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Query\GetPurchaseOrder;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide una orden de compra por su id.
 */
final readonly class GetPurchaseOrder implements Query
{
    public function __construct(
        public string $purchaseOrderId,
    ) {}
}
