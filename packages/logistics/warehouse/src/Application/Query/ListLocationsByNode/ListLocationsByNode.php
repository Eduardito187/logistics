<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListLocationsByNode;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide las ubicaciones de un nodo (opcionalmente solo las activas), paginadas.
 */
final readonly class ListLocationsByNode implements Query
{
    public function __construct(
        public string $nodeId,
        public ?bool $activeOnly = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
