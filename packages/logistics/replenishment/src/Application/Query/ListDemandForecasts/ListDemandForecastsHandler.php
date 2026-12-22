<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Query\ListDemandForecasts;

use Logistics\Replenishment\Application\ReadModel\DemandForecastView;
use Logistics\Replenishment\Domain\Contract\DemandForecastStore;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lee el READ MODEL de pronóstico de demanda ya calculado (C2-evo): el admin consulta la última estimación por
 * SKU×nodo SIN recomputar el suavizado. Con `limit` devuelve una Page (ítems + total); sin él, la lista entera.
 *
 * @implements QueryHandler<ListDemandForecasts, list<DemandForecastView>|Page<DemandForecastView>>
 */
final readonly class ListDemandForecastsHandler implements QueryHandler
{
    public function __construct(
        private DemandForecastStore $store,
    ) {}

    /**
     * @return list<DemandForecastView>|Page<DemandForecastView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListDemandForecasts);

        // Sin límite: lista completa (se acota con un tope alto para no cargar la tabla entera por accidente).
        $limit = $query->limit ?? 10000;
        $offset = $query->offset ?? 0;

        $views = [];
        foreach ($this->store->paginate($query->nodeId, $query->method, $limit, $offset) as $row) {
            $views[] = DemandForecastView::fromRow($row);
        }

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->store->count($query->nodeId, $query->method));
    }
}
