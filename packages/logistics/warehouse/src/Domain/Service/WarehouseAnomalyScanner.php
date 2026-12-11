<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

/**
 * Detector de anomalías por REGLA (AI-002): recorre los bins del layout y marca lo "inusual" con reglas
 * deterministas y explicables sobre las métricas que ya existen —sin ML, sin datos nuevos—:
 *
 *   - sobre-capacidad: el volumen usado supera el máximo declarado del bin;
 *   - outlier de ocupación: la ocupación del bin se aparta de la MEDIA del nodo más de `zThreshold`
 *     desviaciones estándar (alto = saturado; bajo = espacio desaprovechado teniendo stock);
 *   - stock envejecido: la entrada más antigua con stock supera `staleDays` días;
 *   - conteo inconsistente: el bin tiene unidades pero cero SKUs distintos contados.
 *
 * PHP puro y DETERMINISTA: no consulta nada, recibe los bins (primitivos del layout) y el `$now` como
 * colaborador (igual que SceneBuilder, para no mezclar relojes/zonas). El resultado va ordenado por
 * severidad (desc) y luego por código del bin (asc) para que el repintado sea estable.
 */
final class WarehouseAnomalyScanner
{
    /** Mínimo de bins con ocupación conocida para que el análisis estadístico (outliers) tenga sentido. */
    private const int MIN_SAMPLE_FOR_STATS = 5;

    /**
     * @param  list<array{location_id: string, code: string, zone: string, aisle: ?string, max_volume_m3: ?float, used_volume_m3: ?float, occupied_qty: int, distinct_skus: int, oldest_stock_at: ?string}> $bins
     * @param  float                                                                                                                                                                                        $zThreshold desviaciones estándar a partir de las cuales la ocupación es outlier
     * @param  int                                                                                                                                                                                          $staleDays  días a partir de los cuales el stock más viejo se marca envejecido
     * @return list<WarehouseAnomaly>
     */
    public function scan(array $bins, DateTimeImmutable $now, float $zThreshold = 2.0, int $staleDays = 180): array
    {
        $occupancies = $this->occupancies($bins);
        [$mean, $stdDev] = $this->meanAndStdDev(array_values($occupancies));

        $anomalies = [];
        foreach ($bins as $bin) {
            foreach ($this->anomaliesFor($bin, $occupancies, $mean, $stdDev, $zThreshold, $staleDays, $now) as $anomaly) {
                $anomalies[] = $anomaly;
            }
        }

        usort($anomalies, static function (WarehouseAnomaly $a, WarehouseAnomaly $b): int {
            // Más grave primero; empate: código del bin ascendente (determinista).
            return $b->severityRank() <=> $a->severityRank() ?: strcmp($a->code, $b->code);
        });

        return $anomalies;
    }

    /**
     * Todas las anomalías que dispara un bin (puede ser más de una: p. ej. sobre-capacidad y envejecido).
     *
     * @param  array{location_id: string, code: string, zone: string, aisle: ?string, max_volume_m3: ?float, used_volume_m3: ?float, occupied_qty: int, distinct_skus: int, oldest_stock_at: ?string} $bin
     * @param  array<string, float>                                                                                                                                                                   $occupancies ocupación por location_id (solo los bins medibles)
     * @return list<WarehouseAnomaly>
     */
    private function anomaliesFor(
        array $bin,
        array $occupancies,
        float $mean,
        float $stdDev,
        float $zThreshold,
        int $staleDays,
        DateTimeImmutable $now,
    ): array {
        $out = [];
        $locationId = $bin['location_id'];
        $used = $bin['used_volume_m3'];
        $max = $bin['max_volume_m3'];

        // Sobre-capacidad: el volumen usado supera el máximo declarado (ambos conocidos).
        if ($used !== null && $max !== null && $max > 0.0 && $used > $max) {
            $percent = (int) round(($used / $max) * 100);
            $out[] = $this->make($bin, WarehouseAnomaly::TYPE_OVER_CAPACITY, 'critical',
                "Bin is over capacity: {$percent}% of declared volume is in use.");
        }

        // Outlier de ocupación por desviación estándar (solo si hay muestra suficiente y dispersión real).
        if ($stdDev > 0.0 && count($occupancies) >= self::MIN_SAMPLE_FOR_STATS && isset($occupancies[$locationId])) {
            $z = ($occupancies[$locationId] - $mean) / $stdDev;
            $meanPct = (int) round($mean * 100);
            $occPct = (int) round($occupancies[$locationId] * 100);
            if ($z >= $zThreshold && ($used === null || $max === null || $used <= $max)) {
                $out[] = $this->make($bin, WarehouseAnomaly::TYPE_OCCUPANCY_OUTLIER_HIGH, 'warning',
                    "Occupancy {$occPct}% is well above the node average of {$meanPct}%.");
            } elseif ($z <= -$zThreshold && $bin['occupied_qty'] > 0) {
                $out[] = $this->make($bin, WarehouseAnomaly::TYPE_OCCUPANCY_OUTLIER_LOW, 'info',
                    "Occupancy {$occPct}% is well below the node average of {$meanPct}%.");
            }
        }

        // Stock envejecido: la entrada más antigua supera el umbral de días.
        $ageDays = $this->ageDays($bin['oldest_stock_at'], $now);
        if ($ageDays !== null && $ageDays > $staleDays) {
            $severity = $ageDays > $staleDays * 2 ? 'serious' : 'warning';
            $out[] = $this->make($bin, WarehouseAnomaly::TYPE_STALE_STOCK, $severity,
                "Oldest stock has been here {$ageDays} days (threshold {$staleDays}).");
        }

        // Conteo inconsistente: hay unidades pero ningún SKU distinto contado.
        if ($bin['occupied_qty'] > 0 && $bin['distinct_skus'] === 0) {
            $out[] = $this->make($bin, WarehouseAnomaly::TYPE_COUNT_MISMATCH, 'serious',
                "Bin holds {$bin['occupied_qty']} units but no distinct SKU is counted.");
        }

        return $out;
    }

    /**
     * Ocupación (used/max, acotada a [0,1]) por location_id, SOLO para los bins con capacidad y uso conocidos.
     *
     * @param  list<array{location_id: string, max_volume_m3: ?float, used_volume_m3: ?float}> $bins
     * @return array<string, float>
     */
    private function occupancies(array $bins): array
    {
        $out = [];
        foreach ($bins as $bin) {
            $used = $bin['used_volume_m3'];
            $max = $bin['max_volume_m3'];
            if ($used === null || $max === null || $max <= 0.0) {
                continue;
            }
            $out[$bin['location_id']] = max(0.0, min(1.0, $used / $max));
        }

        return $out;
    }

    /**
     * Media y desviación estándar POBLACIONAL de una muestra; [0.0, 0.0] si está vacía.
     *
     * @param  list<float>               $values
     * @return array{0: float, 1: float}
     */
    private function meanAndStdDev(array $values): array
    {
        $count = count($values);
        if ($count === 0) {
            return [0.0, 0.0];
        }

        $mean = array_sum($values) / $count;
        $variance = 0.0;
        foreach ($values as $value) {
            $variance += ($value - $mean) ** 2;
        }

        return [$mean, sqrt($variance / $count)];
    }

    /**
     * Días desde la entrada más antigua hasta `$now`; null si no hay fecha o no se puede interpretar.
     */
    private function ageDays(?string $oldestStockAt, DateTimeImmutable $now): ?int
    {
        if ($oldestStockAt === null || trim($oldestStockAt) === '') {
            return null;
        }

        try {
            $oldest = new DateTimeImmutable($oldestStockAt);
        } catch (\Exception) {
            return null;
        }

        return max(0, (int) floor(($now->getTimestamp() - $oldest->getTimestamp()) / 86400));
    }

    /**
     * Arma la anomalía con la identidad del bin.
     *
     * @param array{location_id: string, code: string, zone: string, aisle: ?string} $bin
     */
    private function make(array $bin, string $type, string $severity, string $reason): WarehouseAnomaly
    {
        return new WarehouseAnomaly(
            $bin['location_id'],
            $bin['code'],
            $bin['zone'],
            $bin['aisle'],
            $type,
            $severity,
            $reason,
        );
    }
}
