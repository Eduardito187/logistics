<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\NationalizeBondedEntry;

use Logistics\Customs\Application\Service\ImportCostingResolver;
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
 * Antes de nacionalizar calcula el COSTEO NACIONALIZADO (landed cost) con el servicio de dominio: así el
 * `unit_cost_cents` que llega a inventory es el costo real importado (CIF + tributos + prorrateo), no el
 * crudo (I-001/I-002). El contrato del evento con inventory se mantiene EXACTO (mismo campo, enriquecido).
 *
 * @implements CommandHandler<NationalizeBondedEntry>
 */
final readonly class NationalizeBondedEntryHandler implements CommandHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
        private RecordDomainEvents $recordEvents,
        private ImportCostingResolver $costing,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof NationalizeBondedEntry);

        $entry = $this->entries->findById(BondedEntryId::fromString($command->bondedEntryId));
        if ($entry === null) {
            throw CustomsException::because('La entrada en depósito no existe.');
        }

        $costing = $this->costing->resolve($entry);
        $entry->nationalize($command->warehouseIdOverride, $costing);

        $this->entries->save($entry);

        $this->recordEvents->record($entry->releaseEvents(), 'customs.bonded_entry');
    }
}
