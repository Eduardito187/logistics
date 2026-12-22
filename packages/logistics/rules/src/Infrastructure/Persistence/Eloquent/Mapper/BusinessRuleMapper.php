<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Domain\ValueObject\RuleAction;
use Logistics\Rules\Domain\ValueObject\RuleCondition;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Model\BusinessRuleRecord;

/**
 * Traduce entre el agregado BusinessRule (dominio) y su fila Eloquent. Único punto que conoce ambos.
 */
final class BusinessRuleMapper
{
    public function toDomain(BusinessRuleRecord $record): BusinessRule
    {
        return BusinessRule::reconstitute(
            BusinessRuleId::fromString($record->id),
            $record->name,
            $record->trigger_event,
            RuleCondition::fromArray($record->condition),
            RuleAction::fromArray($record->action),
            $record->priority,
            $record->active,
        );
    }

    /**
     * @return array{id: string, name: string, trigger_event: string, condition: array{field: string|null, operator: string, value: string|null, window_seconds: int|null}, action: array{type: string, params: array<string, string>}, priority: int, active: bool}
     */
    public function toRow(BusinessRule $rule): array
    {
        return [
            'id' => $rule->id()->toString(),
            'name' => $rule->name(),
            'trigger_event' => $rule->triggerEvent(),
            'condition' => $rule->condition()->toArray(),
            'action' => $rule->action()->toArray(),
            'priority' => $rule->priority(),
            'active' => $rule->isActive(),
        ];
    }
}
