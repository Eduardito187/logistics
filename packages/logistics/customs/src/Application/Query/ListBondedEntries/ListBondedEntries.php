<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\ListBondedEntries;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista entradas en depósito transitorio, con filtros opcionales por estado y nodo de depósito.
 */
final readonly class ListBondedEntries implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?string $bondedNodeId = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
