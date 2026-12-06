<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\GetCollectionOrder;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide una orden de recojo multi-origen por su id.
 */
final readonly class GetCollectionOrder implements Query
{
    public function __construct(
        public string $collectionOrderId,
    ) {}
}
