<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\RegisterBondedEntry;

use DateTimeImmutable;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsDocumentType;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Registra la entrada en depósito transitorio, generando su id (UUID v7) y su referencia humana
 * correlativa (`BOND-000123`, nunca el UUID), y publica el hecho al outbox.
 *
 * @implements CommandHandler<RegisterBondedEntry>
 */
final readonly class RegisterBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RegisterBondedEntry);

        $lines = [];
        foreach ($command->lines as $line) {
            $lines[] = BondedLine::of(
                (string) $line['sku'],
                (int) $line['quantity'],
                (int) $line['unit_cost_cents'],
            );
        }
        if ($lines === []) {
            throw CustomsException::because('La entrada en depósito debe tener al menos una línea.');
        }

        $documents = [];
        foreach ($command->documents as $document) {
            $issuedAt = $document['issued_at'] ?? null;
            $documents[] = CustomsDocument::of(
                CustomsDocumentType::fromLoose((string) $document['type']),
                (string) $document['reference'],
                is_string($issuedAt) ? $issuedAt : null,
            );
        }

        $entry = BondedEntry::register(
            $this->entries->nextIdentity(),
            $this->entries->nextReference(),
            $command->bondedNodeId,
            $command->destinationWarehouseId,
            $command->currency,
            new DateTimeImmutable($command->deadline),
            $lines,
            $command->supplierId,
            $command->purchaseOrderNumber,
            $command->incoterm,
            $documents,
        );

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
