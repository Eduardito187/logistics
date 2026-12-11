<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\ListBondedEntriesPage;

use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Application\ReadModel\PaginatedBondedEntries;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve una página de entradas en depósito como proyecciones de lectura, paginada/filtrada en SQL.
 *
 * @implements QueryHandler<ListBondedEntriesPage, PaginatedBondedEntries>
 */
final readonly class ListBondedEntriesPageHandler implements QueryHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
    ) {}

    public function handle(Query $query): PaginatedBondedEntries
    {
        assert($query instanceof ListBondedEntriesPage);

        $page = max(1, $query->page);
        $perPage = max(1, min(200, $query->perPage));

        $result = $this->entries->paginate(
            $query->status,
            $query->bondedNodeId,
            $query->supplierId,
            $query->q,
            $page,
            $perPage,
        );

        $items = array_map(
            static fn (BondedEntry $entry): BondedEntryView => BondedEntryView::fromDomain($entry),
            $result['items'],
        );

        return new PaginatedBondedEntries($items, $result['total'], $page, $perPage);
    }
}
