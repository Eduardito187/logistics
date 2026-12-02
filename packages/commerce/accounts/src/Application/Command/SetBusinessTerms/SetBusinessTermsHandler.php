<?php

declare(strict_types=1);

namespace Commerce\Accounts\Application\Command\SetBusinessTerms;

use Commerce\Accounts\Domain\Contract\AccountRepository;
use Commerce\Accounts\Domain\Exception\AccountsException;
use Commerce\Accounts\Domain\ValueObject\AccountId;
use Commerce\Accounts\Domain\ValueObject\BusinessTerms;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Fija (o actualiza) las condiciones comerciales B2B de una cuenta existente de empresa. El agregado
 * rechaza hacerlo sobre una cuenta B2C. Publica el hecho al outbox (misma transacción que el cambio).
 *
 * @implements CommandHandler<SetBusinessTerms>
 */
final readonly class SetBusinessTermsHandler implements CommandHandler
{
    public function __construct(
        private AccountRepository $accounts,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetBusinessTerms);

        $account = $this->accounts->findById(AccountId::fromString($command->accountId));
        if ($account === null) {
            throw AccountsException::because('La cuenta a la que se fijan condiciones B2B no existe.');
        }

        $account->setBusinessTerms(BusinessTerms::of(
            $command->segment,
            $command->paymentTerm,
            $command->defaultTransportMode,
        ));

        $this->accounts->save($account);

        $this->recordEvents->record($account->releaseEvents(), 'accounts.account');
    }
}
