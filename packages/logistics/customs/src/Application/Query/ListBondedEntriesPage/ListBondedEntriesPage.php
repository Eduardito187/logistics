<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\ListBondedEntriesPage;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista PAGINADA de entradas en depósito (I-030): filtra por estado/nodo/proveedor y busca por `q`
 * (referencia, número de DUI o proveedor del exterior). Pagina en SQL.
 */
final readonly class ListBondedEntriesPage implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?string $bondedNodeId = null,
        public ?string $supplierId = null,
        public ?string $q = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {}
}
