<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseNarration;

use DateTimeImmutable;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\AisleCongestionSimulator;
use Logistics\Warehouse\Domain\Service\WarehouseAnomalyScanner;
use Logistics\Warehouse\Domain\Service\WarehouseTourNarrator;

/**
 * Arma el recorrido narrado (AI-004) a partir del layout cacheado del nodo (W-068): calcula el resumen del
 * nodo, corre el detector de anomalías y el simulador de congestión, y pasa las listas priorizadas al
 * {@see WarehouseTourNarrator} (dominio puro, que solo redacta por plantilla). No es un segundo camino de
 * lectura: reusa `warehouseLayout` una sola vez.
 *
 * @implements QueryHandler<GetWarehouseNarration, WarehouseNarrationView>
 */
final readonly class GetWarehouseNarrationHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
        private WarehouseAnomalyScanner $scanner,
        private AisleCongestionSimulator $simulator,
        private WarehouseTourNarrator $narrator,
    ) {}

    public function handle(Query $query): WarehouseNarrationView
    {
        assert($query instanceof GetWarehouseNarration);

        $data = $this->store->warehouseLayout($query->nodeId);
        $bins = $data['bins'];
        $now = new DateTimeImmutable;

        $anomalies = $this->scanner->scan($bins, $now);
        $congestion = $this->simulator->simulate($bins);

        $summary = $this->summary($bins, count($anomalies));

        return new WarehouseNarrationView(
            $query->nodeId,
            $this->narrator->narrate($summary, $anomalies, $congestion),
        );
    }

    /**
     * Resumen grueso del nodo para la panorámica: bins totales, colocados, ocupación media (%) y nº de
     * anomalías. La ocupación media se promedia SOLO sobre los bins medibles (capacidad y uso conocidos).
     *
     * @param  list<array{pos_x: ?float, pos_y: ?float, max_volume_m3: ?float, used_volume_m3: ?float}> $bins
     * @return array{bins_total: int, bins_placed: int, avg_occupancy_pct: int, anomaly_count: int}
     */
    private function summary(array $bins, int $anomalyCount): array
    {
        $placed = 0;
        $occupancySum = 0.0;
        $measurable = 0;
        foreach ($bins as $bin) {
            if ($bin['pos_x'] !== null && $bin['pos_y'] !== null) {
                $placed++;
            }
            $used = $bin['used_volume_m3'];
            $max = $bin['max_volume_m3'];
            if ($used !== null && $max !== null && $max > 0.0) {
                $occupancySum += max(0.0, min(1.0, $used / $max));
                $measurable++;
            }
        }

        return [
            'bins_total' => count($bins),
            'bins_placed' => $placed,
            'avg_occupancy_pct' => $measurable > 0 ? (int) round(($occupancySum / $measurable) * 100) : 0,
            'anomaly_count' => $anomalyCount,
        ];
    }
}
