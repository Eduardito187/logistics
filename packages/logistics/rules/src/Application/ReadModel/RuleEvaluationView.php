<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\ReadModel;

use Logistics\Rules\Domain\Model\RuleEvaluation;

/**
 * Proyección de lectura de una traza de evaluación (auditoría dry-run). Primitivos para consola/API.
 */
final readonly class RuleEvaluationView
{
    /**
     * @param array<string, string> $simulatedActionParams
     */
    private function __construct(
        public string $id,
        public string $ruleId,
        public string $ruleName,
        public string $eventId,
        public string $eventName,
        public bool $matched,
        public bool $wouldExecute,
        public ?string $simulatedAction,
        public array $simulatedActionParams,
        public string $evaluatedAt,
    ) {}

    public static function fromDomain(RuleEvaluation $evaluation): self
    {
        return new self(
            $evaluation->id()->toString(),
            $evaluation->ruleId()->toString(),
            $evaluation->ruleName(),
            $evaluation->eventId(),
            $evaluation->eventName(),
            $evaluation->matched(),
            $evaluation->wouldExecute(),
            $evaluation->simulatedAction()?->value,
            $evaluation->simulatedActionParams(),
            $evaluation->evaluatedAt()->format(DATE_ATOM),
        );
    }

    /**
     * @return array{id: string, rule_id: string, rule_name: string, event_id: string, event_name: string, matched: bool, would_execute: bool, simulated_action: string|null, simulated_action_params: array<string, string>, evaluated_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'rule_id' => $this->ruleId,
            'rule_name' => $this->ruleName,
            'event_id' => $this->eventId,
            'event_name' => $this->eventName,
            'matched' => $this->matched,
            'would_execute' => $this->wouldExecute,
            'simulated_action' => $this->simulatedAction,
            'simulated_action_params' => $this->simulatedActionParams,
            'evaluated_at' => $this->evaluatedAt,
        ];
    }
}
