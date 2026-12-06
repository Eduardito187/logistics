<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AttachCustomsDocument;

use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Adjunta un documento aduanero a la entrada y publica el hecho al outbox.
 *
 * @implements CommandHandler<AttachCustomsDocument>
 */
final readonly class AttachCustomsDocumentHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AttachCustomsDocument);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $entry->attachDocument(CustomsDocument::of(
            CustomsDocumentType::fromLoose($command->type),
            $command->reference,
            $command->issuedAt,
        ));

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
