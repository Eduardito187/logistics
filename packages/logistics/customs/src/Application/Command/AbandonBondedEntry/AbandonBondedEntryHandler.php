<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AbandonBondedEntry;

use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Declara en abandono aduanero una entrada vencida (I-009) y publica el hecho al outbox.
 *
 * @implements CommandHandler<AbandonBondedEntry>
 */
final readonly class AbandonBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AbandonBondedEntry);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $entry->abandon($command->reason, $command->actorUserId, $command->actorDeviceId);

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
