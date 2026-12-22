<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DefineBusinessRule;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Rules\Domain\ValueObject\RuleAction;
use Logistics\Rules\Domain\ValueObject\RuleActionType;
use Logistics\Rules\Domain\ValueObject\RuleCondition;
use Logistics\Rules\Domain\ValueObject\RuleOperator;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Define una regla, la persiste y publica sus eventos (inertes) al outbox dentro de la misma transacción.
 *
 * @implements CommandHandler<DefineBusinessRule>
 */
final readonly class DefineBusinessRuleHandler implements CommandHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DefineBusinessRule);

        $rule = BusinessRule::define(
            $this->rules->nextIdentity(),
            $command->name,
            $command->triggerEvent,
            $this->buildCondition($command),
            RuleAction::of(RuleActionType::fromLoose($command->actionType), $command->actionParams),
            $command->priority,
            $command->active,
        );

        $this->rules->save($rule);

        $this->recordEvents->record($rule->releaseEvents(), 'rules.business_rule');
    }

    private function buildCondition(DefineBusinessRule $command): RuleCondition
    {
        $operator = RuleOperator::fromLoose($command->conditionOperator);
        if ($operator === RuleOperator::Always) {
            return RuleCondition::always();
        }

        return RuleCondition::of(
            $command->conditionField,
            $operator,
            $command->conditionValue,
            $command->conditionWindowSeconds,
        );
    }
}
