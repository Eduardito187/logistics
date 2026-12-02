<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationsForSku;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide en qué ubicaciones está un SKU (de dónde recoger). Acota a un nodo si se indica y, por defecto, a
 * ubicaciones con stock (> 0).
 */
final readonly class GetLocationsForSku implements Query
{
    public function __construct(
        public string $sku,
        public ?string $nodeId = null,
        public bool $withStockOnly = true,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
