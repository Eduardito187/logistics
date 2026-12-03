<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetLotsForPicking;

use Logistics\Inventory\Application\ReadModel\LotView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve los lotes de un almacén/sku ordenados para picking (FEFO por defecto, FIFO opcional) como
 * proyecciones de lectura. El orden lo resuelve el read store en SQL (sin cargar agregados).
 *
 * @implements QueryHandler<GetLotsForPicking, list<LotView>>
 */
final readonly class GetLotsForPickingHandler implements QueryHandler
{
    public function __construct(
        private StockQueryStore $store,
    ) {}

    /**
     * @return list<LotView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetLotsForPicking);

        $rows = $this->store->lotsForPicking(
            $query->warehouseId,
            $query->sku,
            $query->strategy,
            $query->ownerPartyId,
            $query->limit,
        );

        return array_map(static fn (array $row): LotView => LotView::fromRow($row), $rows);
    }
}
