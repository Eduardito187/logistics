<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\GetInventorySummary;

use Logistics\Inventory\Application\ReadModel\InventorySummaryView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve el resumen agregado del inventario como ReadModel para los tiles de cabecera.
 *
 * La agregación (una sola query sobre inventory_lots) la hace el read store en SQL; esta capa solo envuelve
 * el resultado primitivo en el ReadModel. No carga lotes en memoria.
 *
 * @implements QueryHandler<GetInventorySummary, InventorySummaryView>
 */
final readonly class GetInventorySummaryHandler implements QueryHandler
{
    public function __construct(
        private StockQueryStore $store,
    ) {}

    public function handle(Query $query): InventorySummaryView
    {
        assert($query instanceof GetInventorySummary);

        return InventorySummaryView::fromRow($this->store->inventorySummary($query->warehouseId));
    }
}
