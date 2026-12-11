<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\PresentImportDeclaration;

use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\CustomsRegime;
use Logistics\Customs\Domain\ValueObject\DuiNumber;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Presenta la DUI/DIM de una entrada (valida el número como {@see DuiNumber}) y publica el hecho al outbox.
 *
 * @implements CommandHandler<PresentImportDeclaration>
 */
final readonly class PresentImportDeclarationHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof PresentImportDeclaration);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $entry->presentDeclaration(
            DuiNumber::of($command->duiNumber),
            $command->customsOffice,
            CustomsRegime::tryFromLoose($command->regime),
            $command->actorUserId,
            $command->actorDeviceId,
        );

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
