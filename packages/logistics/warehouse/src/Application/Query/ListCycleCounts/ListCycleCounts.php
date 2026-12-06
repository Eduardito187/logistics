<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListCycleCounts;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el historial de conteos cíclicos, opcionalmente acotado a un nodo y/o a un SKU, paginado. Más reciente
 * primero.
 */
final readonly class ListCycleCounts implements Query
{
    public function __construct(
        public ?string $nodeId = null,
        public ?string $sku = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
