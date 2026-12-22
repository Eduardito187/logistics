<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\ListRuleEvaluations;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista las evaluaciones más recientes del registro de auditoría (dry-run), opcionalmente por evento.
 */
final readonly class ListRuleEvaluations implements Query
{
    public function __construct(
        public int $limit = 100,
        public ?string $eventName = null,
    ) {}
}
