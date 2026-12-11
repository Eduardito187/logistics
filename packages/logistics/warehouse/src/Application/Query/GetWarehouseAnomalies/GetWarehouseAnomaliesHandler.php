<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseAnomalies;

use DateTimeImmutable;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\WarehouseAnomalyScanner;

/**
 * Corre el detector de anomalías (AI-002) sobre el layout cacheado del nodo (W-068) y devuelve la lista
 * acotada al tope pedido. El cómputo es del dominio puro ({@see WarehouseAnomalyScanner}); el `$now` se fija
 * acá, en el borde (como la escena), para no mezclar relojes.
 *
 * @implements QueryHandler<GetWarehouseAnomalies, WarehouseAnomaliesView>
 */
final readonly class GetWarehouseAnomaliesHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
        private WarehouseAnomalyScanner $scanner,
    ) {}

    public function handle(Query $query): WarehouseAnomaliesView
    {
        assert($query instanceof GetWarehouseAnomalies);

        $data = $this->store->warehouseLayout($query->nodeId);

        $anomalies = $this->scanner->scan(
            $data['bins'],
            new DateTimeImmutable,
            max(0.0, $query->zThreshold),
            max(1, $query->staleDays),
        );

        return new WarehouseAnomaliesView(
            $query->nodeId,
            array_slice($anomalies, 0, max(1, $query->limit)),
        );
    }
}
