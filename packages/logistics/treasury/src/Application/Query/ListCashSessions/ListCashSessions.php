<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Query\ListCashSessions;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista sesiones de caja (COD), con filtros opcionales por actor, fecha de jornada y estado.
 */
final readonly class ListCashSessions implements Query
{
    public function __construct(
        public ?string $actorId = null,
        public ?string $sessionDate = null,
        public ?string $status = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
