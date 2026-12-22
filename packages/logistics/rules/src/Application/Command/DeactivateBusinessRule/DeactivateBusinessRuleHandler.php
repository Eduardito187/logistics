<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DeactivateBusinessRule;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Exception\RulesException;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Desactiva una regla (idempotente). Lanza si no existe.
 *
 * @implements CommandHandler<DeactivateBusinessRule>
 */
final readonly class DeactivateBusinessRuleHandler implements CommandHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DeactivateBusinessRule);

        $rule = $this->rules->findById(BusinessRuleId::fromString($command->ruleId));
        if ($rule === null) {
            throw RulesException::ruleNotFound($command->ruleId);
        }

        $rule->deactivate();
        $this->rules->save($rule);

        $this->recordEvents->record($rule->releaseEvents(), 'rules.business_rule');
    }
}
