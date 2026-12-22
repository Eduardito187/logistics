<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Rules\Domain\Contract\RuleEvaluationLog;
use Logistics\Rules\Domain\Model\RuleEvaluation;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Mapper\RuleEvaluationMapper;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Model\RuleEvaluationRecord;

/**
 * Implementación Eloquent del registro de auditoría append-only. Idempotente por (regla, evento): un
 * upsert por esa clave natural tolera la reentrega at-least-once del outbox sin duplicar filas.
 */
final readonly class EloquentRuleEvaluationLog implements RuleEvaluationLog
{
    public function __construct(
        private RuleEvaluationMapper $mapper = new RuleEvaluationMapper,
    ) {}

    public function append(RuleEvaluation $evaluation): void
    {
        $row = $this->mapper->toRow($evaluation);
        RuleEvaluationRecord::query()->updateOrCreate(
            ['rule_id' => $row['rule_id'], 'event_id' => $row['event_id']],
            $row,
        );
    }

    public function existsFor(BusinessRuleId $ruleId, string $eventId): bool
    {
        return RuleEvaluationRecord::query()
            ->where('rule_id', $ruleId->toString())
            ->where('event_id', $eventId)
            ->exists();
    }

    public function recent(int $limit, ?string $eventName = null): array
    {
        $query = RuleEvaluationRecord::query()
            ->orderByDesc('evaluated_at')
            ->limit(max(1, $limit));

        if ($eventName !== null) {
            $query->where('event_name', $eventName);
        }

        return array_values($query
            ->get()
            ->map(fn (RuleEvaluationRecord $record): RuleEvaluation => $this->mapper->toDomain($record))
            ->all());
    }
}
