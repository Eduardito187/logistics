<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry;

use Logistics\Customs\Application\Service\ImportCostingResolver;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Nacionaliza por partes la mercadería de una entrada (I-015/I-016) y publica un PIN
 * (`customs.goods_nationalized`) por cada lote aceptado. El costeo nacionalizado (landed cost) se calcula
 * sobre la entrada completa, de modo que el `unit_cost_cents` sea estable entre lotes.
 *
 * @implements CommandHandler<PartiallyNationalizeBondedEntry>
 */
final readonly class PartiallyNationalizeBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
        private ImportCostingResolver $costing,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof PartiallyNationalizeBondedEntry);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $costing = $this->costing->resolve($entry);
        // El actor (I-035) viaja en el comando para auditoría en Presentation; el PIN de stock no lo lleva
        // (su contrato con inventory se mantiene EXACTO).
        $entry->nationalizePartial($command->decisions, $command->warehouseIdOverride, $costing);

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
