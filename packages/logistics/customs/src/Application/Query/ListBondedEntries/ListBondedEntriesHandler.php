<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\ListBondedEntries;

use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las entradas en depósito como proyecciones de lectura, con filtros opcionales.
 *
 * @implements QueryHandler<ListBondedEntries, list<BondedEntryView>>
 */
final readonly class ListBondedEntriesHandler implements QueryHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
    ) {}

    /**
     * @return list<BondedEntryView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListBondedEntries);

        $entries = $this->entries->filter($query->status, $query->bondedNodeId);

        return array_map(
            static fn (BondedEntry $entry): BondedEntryView => BondedEntryView::fromDomain($entry),
            $entries,
        );
    }
}
