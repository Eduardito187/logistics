<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\NationalizeBondedEntry;

use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Nacionaliza la mercadería de la entrada y publica el evento PIN (customs.goods_nationalized) al outbox
 * (lo consume inventory para crear stock propio en el almacén destino).
 *
 * @implements CommandHandler<NationalizeBondedEntry>
 */
final readonly class NationalizeBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof NationalizeBondedEntry);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $entry->nationalize($command->warehouseIdOverride);

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
