<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Query\ListCarriers;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista los transportistas. Opcionalmente filtra por estado.
 *
 * `$limit`/`$offset` son opcionales (null = sin recorte): al paginar bajan LIMIT/OFFSET a SQL y el handler
 * devuelve una Page (ítems + total del COUNT con el mismo filtro) en vez de materializar toda la tabla.
 */
final readonly class ListCarriers implements Query
{
    public function __construct(
        public ?string $status = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
