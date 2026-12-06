<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Command\ReconcileCashSession;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Exception\TreasuryException;
use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;

/**
 * Concilia una sesión de caja (COD) y publica el hecho al outbox. Resuelve la caja por id o por su clave
 * natural (actor + fecha de jornada).
 *
 * @implements CommandHandler<ReconcileCashSession>
 */
final readonly class ReconcileCashSessionHandler implements CommandHandler
{
    public function __construct(
        private CashSessionRepository $sessions,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReconcileCashSession);

        $session = $this->resolve($command);
        if ($session === null) {
            throw TreasuryException::because('La sesión de caja no existe.');
        }

        $session->reconcile($command->declaredCents, $command->reconciledBy);

        $this->sessions->save($session);

        $this->recordEvents->record($session->releaseEvents(), 'treasury.cash_session');
    }

    private function resolve(ReconcileCashSession $command): ?CashSession
    {
        if ($command->cashSessionId !== null && $command->cashSessionId !== '') {
            return $this->sessions->findById(CashSessionId::fromString($command->cashSessionId));
        }

        if ($command->actorId !== null && $command->actorId !== '' && $command->sessionDate !== null && $command->sessionDate !== '') {
            return $this->sessions->findOpenByActorAndDate($command->actorId, $command->sessionDate);
        }

        throw TreasuryException::because('La conciliación requiere el id de la caja o el actor y la fecha de la jornada.');
    }
}
