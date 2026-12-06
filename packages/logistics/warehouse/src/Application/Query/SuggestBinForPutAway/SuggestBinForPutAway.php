<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\SuggestBinForPutAway;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la sugerencia de bin óptimo para ubicar (put-away) una cantidad de un SKU en un nodo (OLA VI, F11.3).
 * Devuelve los mejores candidatos rankeados por la SlottingPolicy.
 */
final readonly class SuggestBinForPutAway implements Query
{
    public function __construct(
        public string $sku,
        public string $nodeId,
        public int $quantity,
        public int $limit = 5,
    ) {}
}
