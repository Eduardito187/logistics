<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Domain\Service;

use DateTimeImmutable;
use Logistics\FleetOps\Domain\ValueObject\FuelAnomaly;

/**
 * Detector de anomalías de COMBUSTIBLE por REGLA (C4): recorre la serie de cargas de cada vehículo y marca lo
 * "inusual" con reglas deterministas y explicables sobre los datos que ya existen —sin ML, sin datos nuevos—:
 *
 *   - rendimiento (km/l) del tramo fuera de ±`zThreshold` desviaciones estándar respecto a la media
 *     histórica del propio vehículo (consumo alto = posible fuga/robo; consumo bajo = lectura dudosa);
 *   - litros cargados por encima de la capacidad declarada del tanque (si el dato existe);
 *   - odómetro que retrocede entre cargas, o salto absurdo hacia adelante (lectura inconsistente);
 *   - dos cargas demasiado seguidas en el tiempo (posible duplicado o fraude).
 *
 * PHP puro y DETERMINISTA: no consulta nada; recibe la serie por vehículo (primitivos del read store) ya
 * resuelta en el borde. El resultado va ordenado por severidad (desc) y luego por fecha y carga (asc) para
 * que el listado sea estable corrida a corrida.
 */
final class FuelAnomalyScanner
{
    /** Mínimo de tramos medibles para que el análisis estadístico (outliers de rendimiento) tenga sentido. */
    private const int MIN_SAMPLE_FOR_STATS = 4;

    /**
     * @param  list<array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>}> $series            serie de cargas por vehículo
     * @param  float                                                                                                                                                                         $zThreshold        desviaciones estándar a partir de las cuales el rendimiento del tramo es outlier
     * @param  float                                                                                                                                                                         $minGapHours       horas mínimas entre dos cargas; por debajo se marca "demasiado seguidas"
     * @param  int                                                                                                                                                                           $maxOdometerJumpKm salto de odómetro (km) entre dos cargas a partir del cual es absurdo
     * @return list<FuelAnomaly>
     */
    public function scan(array $series, float $zThreshold = 2.0, float $minGapHours = 2.0, int $maxOdometerJumpKm = 2000): array
    {
        $anomalies = [];
        foreach ($series as $vehicle) {
            foreach ($this->scanVehicle($vehicle, $zThreshold, $minGapHours, $maxOdometerJumpKm) as $anomaly) {
                $anomalies[] = $anomaly;
            }
        }

        usort($anomalies, static function (FuelAnomaly $a, FuelAnomaly $b): int {
            // Más grave primero; empate: fecha ascendente y luego id de carga (determinista).
            return $b->severityRank() <=> $a->severityRank()
                ?: strcmp((string) $a->refueledAt, (string) $b->refueledAt)
                ?: strcmp((string) $a->refuelId, (string) $b->refuelId);
        });

        return $anomalies;
    }

    /**
     * Todas las anomalías de un vehículo. Las cargas se reordenan por fecha (y id) para no depender del orden
     * de entrada: el análisis es sobre la cronología real.
     *
     * @param  array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>} $vehicle
     * @return list<FuelAnomaly>
     */
    private function scanVehicle(array $vehicle, float $zThreshold, float $minGapHours, int $maxOdometerJumpKm): array
    {
        $vehicleId = $vehicle['vehicle_id'];
        $tankLiters = $vehicle['tank_liters'];
        $refuels = $this->ordered($vehicle['refuels']);

        $out = [];
        $out = array_merge($out, $this->capacityAnomalies($vehicleId, $tankLiters, $refuels));
        $out = array_merge($out, $this->odometerAnomalies($vehicleId, $refuels, $maxOdometerJumpKm));
        $out = array_merge($out, $this->rapidRefuelAnomalies($vehicleId, $refuels, $minGapHours));
        $out = array_merge($out, $this->efficiencyAnomalies($vehicleId, $refuels, $zThreshold));

        return $out;
    }

    /**
     * Carga con litros por encima de la capacidad del tanque (si se conoce): físicamente imposible → crítico.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<FuelAnomaly>
     */
    private function capacityAnomalies(string $vehicleId, ?float $tankLiters, array $refuels): array
    {
        if ($tankLiters === null || $tankLiters <= 0.0) {
            return [];
        }

        $out = [];
        foreach ($refuels as $refuel) {
            if ($refuel['liters'] > $tankLiters) {
                $percent = (int) round(($refuel['liters'] / $tankLiters) * 100);
                $out[] = new FuelAnomaly(
                    $vehicleId,
                    $refuel['refuel_id'],
                    FuelAnomaly::TYPE_TANK_CAPACITY_EXCEEDED,
                    'critical',
                    sprintf('Refuel of %.2f L exceeds the %.2f L tank capacity (%d%%).', $refuel['liters'], $tankLiters, $percent),
                    $refuel['refueled_at'],
                );
            }
        }

        return $out;
    }

    /**
     * Odómetro que retrocede (imposible → grave) o que salta más de lo razonable entre dos cargas (aviso).
     * Compara cada carga con odómetro contra la carga anterior que también tenía odómetro.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<FuelAnomaly>
     */
    private function odometerAnomalies(string $vehicleId, array $refuels, int $maxOdometerJumpKm): array
    {
        $out = [];
        $lastKm = null;
        foreach ($refuels as $refuel) {
            $km = $refuel['odometer_km'];
            if ($km === null) {
                continue;
            }
            if ($lastKm !== null) {
                if ($km < $lastKm) {
                    $out[] = new FuelAnomaly(
                        $vehicleId,
                        $refuel['refuel_id'],
                        FuelAnomaly::TYPE_ODOMETER_ROLLBACK,
                        'serious',
                        sprintf('Odometer dropped from %d km to %d km between refuels.', $lastKm, $km),
                        $refuel['refueled_at'],
                    );
                } elseif ($km - $lastKm > $maxOdometerJumpKm) {
                    $out[] = new FuelAnomaly(
                        $vehicleId,
                        $refuel['refuel_id'],
                        FuelAnomaly::TYPE_ODOMETER_JUMP,
                        'warning',
                        sprintf('Odometer jumped %d km between consecutive refuels (threshold %d km).', $km - $lastKm, $maxOdometerJumpKm),
                        $refuel['refueled_at'],
                    );
                }
            }
            $lastKm = $km;
        }

        return $out;
    }

    /**
     * Dos cargas con una separación temporal menor al mínimo (posible duplicado o fraude). Se atribuye a la
     * segunda carga del par.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<FuelAnomaly>
     */
    private function rapidRefuelAnomalies(string $vehicleId, array $refuels, float $minGapHours): array
    {
        if ($minGapHours <= 0.0) {
            return [];
        }

        $out = [];
        $previous = null;
        foreach ($refuels as $refuel) {
            $at = $this->parse($refuel['refueled_at']);
            if ($at !== null && $previous !== null) {
                $gapHours = ($at->getTimestamp() - $previous->getTimestamp()) / 3600.0;
                if ($gapHours >= 0.0 && $gapHours < $minGapHours) {
                    $out[] = new FuelAnomaly(
                        $vehicleId,
                        $refuel['refuel_id'],
                        FuelAnomaly::TYPE_RAPID_REFUEL,
                        'warning',
                        sprintf('Two refuels only %.1f hours apart (minimum expected %.1f h).', $gapHours, $minGapHours),
                        $refuel['refueled_at'],
                    );
                }
            }
            if ($at !== null) {
                $previous = $at;
            }
        }

        return $out;
    }

    /**
     * Rendimiento (km/l) por tramo "tanque lleno a tanque lleno" cuyo valor se aparta de la media histórica
     * del vehículo más de `zThreshold` desviaciones estándar. Se atribuye a la carga que cierra el tramo.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<FuelAnomaly>
     */
    private function efficiencyAnomalies(string $vehicleId, array $refuels, float $zThreshold): array
    {
        $segments = $this->segments($refuels);
        if (count($segments) < self::MIN_SAMPLE_FOR_STATS || $zThreshold <= 0.0) {
            return [];
        }

        [$mean, $stdDev] = $this->meanAndStdDev(array_map(static fn (array $s): float => $s['km_per_liter'], $segments));
        if ($stdDev <= 0.0) {
            return [];
        }

        $out = [];
        foreach ($segments as $segment) {
            $z = ($segment['km_per_liter'] - $mean) / $stdDev;
            if (abs($z) < $zThreshold) {
                continue;
            }

            // Un desvío muy grande (≥ 2×umbral) sube a "serious"; el resto queda en "warning".
            $severity = abs($z) >= $zThreshold * 2 ? 'serious' : 'warning';
            $out[] = new FuelAnomaly(
                $vehicleId,
                $segment['refuel_id'],
                FuelAnomaly::TYPE_EFFICIENCY_OUTLIER,
                $severity,
                sprintf(
                    'Segment fuel efficiency of %.2f km/L deviates from the vehicle average of %.2f km/L (%+.1fσ).',
                    $segment['km_per_liter'],
                    $mean,
                    $z,
                ),
                $segment['refueled_at'],
            );
        }

        return $out;
    }

    /**
     * Tramos de rendimiento entre llenados a tanque lleno consecutivos con odómetro: km recorridos dividido
     * por los litros cargados desde el llenado anterior (método "tanque lleno a tanque lleno", igual que
     * GetFuelConsumption). Un km/l por tramo, atado a la carga que lo cierra.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<array{km_per_liter: float, refuel_id: string, refueled_at: string}>
     */
    private function segments(array $refuels): array
    {
        $segments = [];
        $prevFullKm = null;
        $litersSinceFull = 0.0;
        foreach ($refuels as $refuel) {
            if ($prevFullKm !== null) {
                $litersSinceFull += $refuel['liters'];
            }
            if ($refuel['full_tank'] && $refuel['odometer_km'] !== null) {
                if ($prevFullKm !== null) {
                    $km = $refuel['odometer_km'] - $prevFullKm;
                    if ($km > 0 && $litersSinceFull > 0.0) {
                        $segments[] = [
                            'km_per_liter' => round($km / $litersSinceFull, 2),
                            'refuel_id' => $refuel['refuel_id'],
                            'refueled_at' => $refuel['refueled_at'],
                        ];
                    }
                }
                $prevFullKm = $refuel['odometer_km'];
                $litersSinceFull = 0.0;
            }
        }

        return $segments;
    }

    /**
     * Ordena las cargas por fecha ascendente, desempatando por id para que el análisis sea determinista
     * aunque el read store devuelva empates en otro orden.
     *
     * @param  list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}> $refuels
     * @return list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>
     */
    private function ordered(array $refuels): array
    {
        usort($refuels, static function (array $a, array $b): int {
            return strcmp($a['refueled_at'], $b['refueled_at']) ?: strcmp($a['refuel_id'], $b['refuel_id']);
        });

        return $refuels;
    }

    /**
     * Media y desviación estándar POBLACIONAL; [0.0, 0.0] si está vacía.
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
     * Interpreta una fecha de carga; null si no se puede (fecha vacía o inválida: no rompe el barrido).
     */
    private function parse(string $refueledAt): ?DateTimeImmutable
    {
        if (trim($refueledAt) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($refueledAt);
        } catch (\Exception) {
            return null;
        }
    }
}
