<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Command\DeleteBusinessRule;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Elimina una regla y graba el hecho (inerte). Idempotente: si no existe, no hace nada.
 *
 * @implements CommandHandler<DeleteBusinessRule>
 */
final readonly class DeleteBusinessRuleHandler implements CommandHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof DeleteBusinessRule);

        $id = BusinessRuleId::fromString($command->ruleId);
        $rule = $this->rules->findById($id);
        if ($rule === null) {
            return;
        }

        $rule->markDeleted();
        $this->rules->delete($id);

        $this->recordEvents->record($rule->releaseEvents(), 'rules.business_rule');
    }
}
