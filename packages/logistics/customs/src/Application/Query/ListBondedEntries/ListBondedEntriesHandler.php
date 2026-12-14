<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Query\ListBondedEntries;

use Logistics\Customs\Application\ReadModel\BondedEntryView;
use Logistics\Customs\Domain\Contract\BondedEntryRepository;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve las entradas en depósito como proyecciones de lectura, con filtros opcionales.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con los
 * mismos filtros). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListBondedEntries, list<BondedEntryView>|Page<BondedEntryView>>
 */
final readonly class ListBondedEntriesHandler implements QueryHandler
{
    public function __construct(
        private BondedEntryRepository $entries,
    ) {}

    /**
     * @return list<BondedEntryView>|Page<BondedEntryView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListBondedEntries);

        $views = array_map(
            static fn (BondedEntry $entry): BondedEntryView => BondedEntryView::fromDomain($entry),
            $this->entries->filter($query->status, $query->bondedNodeId, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->entries->countFilter($query->status, $query->bondedNodeId));
    }
}
