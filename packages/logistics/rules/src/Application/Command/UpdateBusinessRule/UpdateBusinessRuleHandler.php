<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\UpdateBusinessRule;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Exception\RulesException;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Domain\ValueObject\RuleAction;
use Logistics\Rules\Domain\ValueObject\RuleActionType;
use Logistics\Rules\Domain\ValueObject\RuleCondition;
use Logistics\Rules\Domain\ValueObject\RuleOperator;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Edita una regla existente y publica el evento (inerte). Lanza si la regla no existe.
 *
 * @implements CommandHandler<UpdateBusinessRule>
 */
final readonly class UpdateBusinessRuleHandler implements CommandHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof UpdateBusinessRule);

        $rule = $this->rules->findById(BusinessRuleId::fromString($command->ruleId));
        if ($rule === null) {
            throw RulesException::ruleNotFound($command->ruleId);
        }

        $operator = RuleOperator::fromLoose($command->conditionOperator);
        $condition = $operator === RuleOperator::Always
            ? RuleCondition::always()
            : RuleCondition::of($command->conditionField, $operator, $command->conditionValue, $command->conditionWindowSeconds);

        $rule->update(
            $command->name,
            $command->triggerEvent,
            $condition,
            RuleAction::of(RuleActionType::fromLoose($command->actionType), $command->actionParams),
            $command->priority,
        );

        $this->rules->save($rule);

        $this->recordEvents->record($rule->releaseEvents(), 'rules.business_rule');
    }
}
