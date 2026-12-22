<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Model;

use DateTimeImmutable;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Domain\ValueObject\RuleActionType;
use Logistics\Rules\Domain\ValueObject\RuleEvaluationId;

/**
 * Traza de auditoría APPEND-ONLY de una evaluación: qué regla se evaluó contra qué evento del outbox,
 * si matcheó, qué acción HARÍA (simulada) y si HABRÍA ejecutado (`wouldExecute`). Es un hecho pasado
 * inmutable: no muta ni emite eventos de dominio (NO va al outbox, para no realimentar el motor).
 *
 * `wouldExecute` es puramente informativo: en esta ola NO hay camino de ejecución. Lo determina el
 * evaluador como (flag RULES_ENGINE_EXECUTE activo) Y (regla activa) Y (matcheó).
 */
final readonly class RuleEvaluation
{
    /**
     * @param array<string, string> $simulatedActionParams
     */
    private function __construct(
        private RuleEvaluationId $id,
        private BusinessRuleId $ruleId,
        private string $ruleName,
        private string $eventId,
        private string $eventName,
        private bool $matched,
        private bool $wouldExecute,
        private ?RuleActionType $simulatedAction,
        private array $simulatedActionParams,
        private DateTimeImmutable $evaluatedAt,
    ) {}

    /**
     * Graba una evaluación nueva (genera su propia identidad).
     *
     * @param array<string, string> $simulatedActionParams
     */
    public static function record(
        BusinessRuleId $ruleId,
        string $ruleName,
        string $eventId,
        string $eventName,
        bool $matched,
        bool $wouldExecute,
        ?RuleActionType $simulatedAction,
        array $simulatedActionParams,
        DateTimeImmutable $evaluatedAt,
    ): self {
        return new self(
            RuleEvaluationId::generate(),
            $ruleId,
            $ruleName,
            $eventId,
            $eventName,
            $matched,
            $wouldExecute,
            $simulatedAction,
            $simulatedActionParams,
            $evaluatedAt,
        );
    }

    /**
     * Reconstituye desde persistencia.
     *
     * @param array<string, string> $simulatedActionParams
     */
    public static function reconstitute(
        RuleEvaluationId $id,
        BusinessRuleId $ruleId,
        string $ruleName,
        string $eventId,
        string $eventName,
        bool $matched,
        bool $wouldExecute,
        ?RuleActionType $simulatedAction,
        array $simulatedActionParams,
        DateTimeImmutable $evaluatedAt,
    ): self {
        return new self(
            $id,
            $ruleId,
            $ruleName,
            $eventId,
            $eventName,
            $matched,
            $wouldExecute,
            $simulatedAction,
            $simulatedActionParams,
            $evaluatedAt,
        );
    }

    public function id(): RuleEvaluationId
    {
        return $this->id;
    }

    public function ruleId(): BusinessRuleId
    {
        return $this->ruleId;
    }

    public function ruleName(): string
    {
        return $this->ruleName;
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function eventName(): string
    {
        return $this->eventName;
    }

    public function matched(): bool
    {
        return $this->matched;
    }

    public function wouldExecute(): bool
    {
        return $this->wouldExecute;
    }

    public function simulatedAction(): ?RuleActionType
    {
        return $this->simulatedAction;
    }

    /**
     * @return array<string, string>
     */
    public function simulatedActionParams(): array
    {
        return $this->simulatedActionParams;
    }

    public function evaluatedAt(): DateTimeImmutable
    {
        return $this->evaluatedAt;
    }
}
