<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Rules\Domain\Model\RuleEvaluation;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Domain\ValueObject\RuleActionType;
use Logistics\Rules\Domain\ValueObject\RuleEvaluationId;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Model\RuleEvaluationRecord;

/**
 * Traduce entre la traza RuleEvaluation (dominio) y su fila Eloquent. `evaluated_at` viaja como texto
 * ATOM para esquivar el desfase de los casts datetime sobre timestamptz.
 */
final class RuleEvaluationMapper
{
    public function toDomain(RuleEvaluationRecord $record): RuleEvaluation
    {
        /** @var array<string, string> $params */
        $params = $this->normalizeParams($record->simulated_action_params);

        return RuleEvaluation::reconstitute(
            RuleEvaluationId::fromString($record->id),
            BusinessRuleId::fromString($record->rule_id),
            $record->rule_name,
            $record->event_id,
            $record->event_name,
            $record->matched,
            $record->would_execute,
            $record->simulated_action !== null ? RuleActionType::fromLoose($record->simulated_action) : null,
            $params,
            new DateTimeImmutable($record->evaluated_at),
        );
    }

    /**
     * @return array{id: string, rule_id: string, rule_name: string, event_id: string, event_name: string, matched: bool, would_execute: bool, simulated_action: string|null, simulated_action_params: array<string, string>, evaluated_at: string}
     */
    public function toRow(RuleEvaluation $evaluation): array
    {
        return [
            'id' => $evaluation->id()->toString(),
            'rule_id' => $evaluation->ruleId()->toString(),
            'rule_name' => $evaluation->ruleName(),
            'event_id' => $evaluation->eventId(),
            'event_name' => $evaluation->eventName(),
            'matched' => $evaluation->matched(),
            'would_execute' => $evaluation->wouldExecute(),
            'simulated_action' => $evaluation->simulatedAction()?->value,
            'simulated_action_params' => $evaluation->simulatedActionParams(),
            'evaluated_at' => $evaluation->evaluatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @param  array<string, string>|null $raw
     * @return array<string, string>
     */
    private function normalizeParams(?array $raw): array
    {
        if ($raw === null) {
            return [];
        }

        $params = [];
        foreach ($raw as $key => $value) {
            $params[$key] = (string) $value;
        }

        return $params;
    }
}
