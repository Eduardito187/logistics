<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;
use Logistics\Warehouse\Domain\ValueObject\NarrationStop;
use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

/**
 * Narrador del recorrido guiado del gemelo (AI-004, "explicá este almacén/este día"): encadena CÁMARAS del
 * gemelo con texto TEMPLADO. NO genera prosa con un LLM: arma una lista ordenada de paradas, cada una con la
 * CLAVE de plantilla de su título y bullets, y los NÚMEROS REALES ya calculados como params. El cliente
 * resuelve las plantillas (en es.json, inglés con placeholders) y vuela la cámara a `locationIds`.
 *
 * Determinista: mismas entradas → mismas paradas en el mismo orden. Recibe el resumen del nodo y las listas
 * ya priorizadas (anomalías y congestión) del lado Application; no calcula métricas, solo redacta por plantilla.
 */
final class WarehouseTourNarrator
{
    /** Cuántas anomalías del tope se vuelven una parada propia del recorrido. */
    private const int ANOMALY_STOPS = 3;

    /**
     * @param  array{bins_total: int, bins_placed: int, avg_occupancy_pct: int, anomaly_count: int} $summary
     * @param  list<WarehouseAnomaly>                                                                $topAnomalies ya ordenadas por severidad
     * @param  list<AisleCongestionEstimate>                                                         $topCongestion ya ordenadas por índice
     * @return list<NarrationStop>
     */
    public function narrate(array $summary, array $topAnomalies, array $topCongestion): array
    {
        $order = 0;
        $stops = [$this->overview($order++, $summary)];

        foreach (array_slice($topAnomalies, 0, self::ANOMALY_STOPS) as $anomaly) {
            $stops[] = $this->anomalyStop($order++, $anomaly);
        }

        if ($topCongestion !== []) {
            $stops[] = $this->congestionStop($order++, $topCongestion[0]);
        }

        $stops[] = $this->closing($order);

        return $stops;
    }

    /**
     * Parada inicial: panorámica del nodo con los números gruesos del día.
     *
     * @param array{bins_total: int, bins_placed: int, avg_occupancy_pct: int, anomaly_count: int} $summary
     */
    private function overview(int $order, array $summary): NarrationStop
    {
        $bullets = [
            ['key' => 'warehouse.ai.narration.overview.bins', 'params' => [
                'placed' => $summary['bins_placed'],
                'total' => $summary['bins_total'],
            ]],
            ['key' => 'warehouse.ai.narration.overview.occupancy', 'params' => [
                'percent' => $summary['avg_occupancy_pct'],
            ]],
        ];

        $bullets[] = $summary['anomaly_count'] > 0
            ? ['key' => 'warehouse.ai.narration.overview.anomalies', 'params' => ['count' => $summary['anomaly_count']]]
            : ['key' => 'warehouse.ai.narration.overview.anomalies_none', 'params' => []];

        return new NarrationStop($order, 'overview', null, [], 'warehouse.ai.narration.overview.title', $bullets);
    }

    /**
     * Parada por una anomalía: enfoca su bin y explica el motivo (con el motivo en inglés como param).
     */
    private function anomalyStop(int $order, WarehouseAnomaly $anomaly): NarrationStop
    {
        return new NarrationStop(
            $order,
            'bins',
            $anomaly->code,
            [$anomaly->locationId],
            'warehouse.ai.narration.anomaly.title',
            [
                ['key' => 'warehouse.ai.narration.anomaly.bullet', 'params' => [
                    'code' => $anomaly->code,
                    'zone' => $anomaly->zone,
                    'reason' => $anomaly->reason,
                ]],
                ['key' => 'warehouse.ai.narration.anomaly.severity', 'params' => [
                    'severity' => $anomaly->severity,
                ]],
            ],
        );
    }

    /**
     * Parada por el pasillo más congestionado (estimación): enfoca el pasillo y aclara que es una estimación.
     */
    private function congestionStop(int $order, AisleCongestionEstimate $estimate): NarrationStop
    {
        return new NarrationStop(
            $order,
            'aisle',
            $estimate->aisle,
            [],
            'warehouse.ai.narration.congestion.title',
            [
                ['key' => 'warehouse.ai.narration.congestion.bullet', 'params' => [
                    'aisle' => $estimate->aisle,
                    'level' => $estimate->level,
                    'window' => $estimate->window,
                    'index' => $estimate->congestionIndex,
                ]],
                ['key' => 'warehouse.ai.narration.congestion.estimate', 'params' => []],
            ],
        );
    }

    /**
     * Parada de cierre: invita a revisar lo resaltado.
     */
    private function closing(int $order): NarrationStop
    {
        return new NarrationStop(
            $order,
            'overview',
            null,
            [],
            'warehouse.ai.narration.closing.title',
            [['key' => 'warehouse.ai.narration.closing.bullet', 'params' => []]],
        );
    }
}
