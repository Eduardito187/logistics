<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse;

use Logistics\Inventory\Application\ReadModel\LogicalOnHandView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve el on-hand LÓGICO por SKU de un almacén como proyecciones de lectura, sumando todos los dueños.
 *
 * La agregación (SUM por sku) la hace el read store en SQL; esta capa solo envuelve las filas en ReadModels.
 * Es la lectura que el coordinador cruza con el físico de warehouse para la reconciliación (OLA II).
 *
 * @implements QueryHandler<ListLogicalOnHandByWarehouse, list<LogicalOnHandView>>
 */
final readonly class ListLogicalOnHandByWarehouseHandler implements QueryHandler
{
    public function __construct(
        private StockQueryStore $store,
    ) {}

    /**
     * @return list<LogicalOnHandView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListLogicalOnHandByWarehouse);

        $rows = $this->store->logicalOnHandByWarehouse($query->warehouseId, $query->limit, $query->afterSku);

        return array_map(static fn (array $row): LogicalOnHandView => LogicalOnHandView::fromRow($row), $rows);
    }
}
