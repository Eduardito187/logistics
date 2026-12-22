<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\Query\GetEntityTimeline;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el event log (timeline inmutable) de UNA entidad: todos sus hechos de dominio del outbox,
 * identificados por `aggregateType` + `aggregateId`, en orden cronológico y paginados por página/tamaño.
 */
final readonly class GetEntityTimelineQuery implements Query
{
    public function __construct(
        public string $aggregateType,
        public string $aggregateId,
        public int $page,
        public int $perPage,
    ) {}
}
