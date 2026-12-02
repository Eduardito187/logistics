<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLiquidation;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\ReadModel\ValuedReentryView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationDetailView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationView;
use Logistics\Warehouse\Domain\Contract\LiquidationQueryStore;

/**
 * Devuelve el detalle de una liquidación de bodega, o null si no existe.
 *
 * @implements QueryHandler<GetWarehouseLiquidation, WarehouseLiquidationDetailView|null>
 */
final readonly class GetWarehouseLiquidationHandler implements QueryHandler
{
    public function __construct(
        private LiquidationQueryStore $store,
    ) {}

    public function handle(Query $query): ?WarehouseLiquidationDetailView
    {
        assert($query instanceof GetWarehouseLiquidation);

        $row = $this->store->liquidation($query->liquidationId);
        if ($row === null) {
            return null;
        }

        $reentries = array_map(
            static fn (array $r): ValuedReentryView => ValuedReentryView::fromRow($r),
            $this->store->reentriesForLiquidation($query->liquidationId),
        );

        return new WarehouseLiquidationDetailView(WarehouseLiquidationView::fromRow($row), $reentries);
    }
}
