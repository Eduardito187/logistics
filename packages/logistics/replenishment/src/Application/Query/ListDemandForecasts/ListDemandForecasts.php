<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListDemandForecasts;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista el READ MODEL de pronóstico de demanda (C2-evo) ya calculado, con filtros opcionales por nodo y método.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total). Sin `limit`, devuelve
 * la lista completa (uso acotado; el admin siempre pagina).
 */
final readonly class ListDemandForecasts implements Query
{
    public function __construct(
        public ?string $nodeId = null,
        public ?string $method = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
