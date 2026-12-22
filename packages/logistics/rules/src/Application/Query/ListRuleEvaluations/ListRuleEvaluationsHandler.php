<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\ListRuleEvaluations;

use Logistics\Rules\Application\ReadModel\RuleEvaluationView;
use Logistics\Rules\Domain\Contract\RuleEvaluationLog;
use Logistics\Rules\Domain\Model\RuleEvaluation;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las evaluaciones recientes como proyecciones de lectura.
 *
 * @implements QueryHandler<ListRuleEvaluations, list<RuleEvaluationView>>
 */
final readonly class ListRuleEvaluationsHandler implements QueryHandler
{
    public function __construct(
        private RuleEvaluationLog $log,
    ) {}

    /**
     * @return list<RuleEvaluationView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListRuleEvaluations);

        $limit = max(1, $query->limit);
        $evaluations = $this->log->recent($limit, $query->eventName);

        return array_map(
            static fn (RuleEvaluation $evaluation): RuleEvaluationView => RuleEvaluationView::fromDomain($evaluation),
            $evaluations,
        );
    }
}
