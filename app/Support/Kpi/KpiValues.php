<?php

declare(strict_types=1);

namespace App\Support\Kpi;

use App\Support\Cockpit\AnalyticsBoard;
use App\Support\Cockpit\Concerns\ReadsCockpitAggregates;
use Logistics\FleetOps\Application\Query\GetVehicleCostSummary\GetVehicleCostSummary;
use Logistics\FleetOps\Application\Query\GetVehicleUtilization\GetVehicleUtilization;
use Logistics\FleetOps\Application\Query\ListVehicleProfiles\ListVehicleProfiles;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Query\GetDailyKpis\GetDailyKpis;
use Logistics\Shipments\Application\ReadModel\DailyKpisView;
use Throwable;

/**
 * Resolutor del valor REAL de cada KPI del catálogo (OLA V / F9). Lee los read-services ya existentes de
 * cada contexto por el QueryBus (shipments, fleetops, inventory) y el cockpit (efectividad), sin acoplar
 * tablas y SIN exponer UUIDs. Devuelve primitivos en la unidad de presentación del KPI (porcentaje 0–100 o
 * moneda por km). TOLERANTE: si una fuente no existe o falla en este entorno, ese KPI vale null (nunca
 * rompe el tablero). Cacheo corto heredado del cockpit para absorber el polling del panel.
 */
final class KpiValues
{
    use ReadsCockpitAggregates;

    /** Ventana (días) para los KPIs de flota/inventario que miran un período, no un solo día. */
    private const WINDOW_DAYS = 30;

    /** Tope de vehículos a agregar para los KPIs de flota (defensa a escala; suficiente para flota propia). */
    private const VEHICLE_CAP = 500;

    public function __construct(
        private readonly QueryBus $queries,
        private readonly AnalyticsBoard $analytics,
    ) {}

    /**
     * Valor real de cada KPI del catálogo, por código. Null = sin dato / fuente ausente.
     *
     * @return array<string, float|null>
     */
    public function all(): array
    {
        return [
            'on_time_rate' => $this->onTimeRate(),
            'delivery_effectiveness' => $this->deliveryEffectiveness(),
            'cost_per_km' => $this->costPerKm(),
            'fleet_utilization' => $this->fleetUtilization(),
            'stock_turnover' => $this->stockTurnover(),
        ];
    }

    /** Un único KPI por código (null si no está en el catálogo de valores o no hay dato). */
    public function value(string $code): ?float
    {
        return $this->all()[$code] ?? null;
    }

    /**
     * % de entregas del día dentro de la ventana comprometida (GetDailyKpis.onTimeRate, 0..1 → 0–100).
     */
    private function onTimeRate(): ?float
    {
        try {
            return $this->remember('kpi:on_time_rate:'.$this->startOfToday()->toDateString(), function (): ?float {
                $view = $this->queries->ask(new GetDailyKpis(
                    date: $this->startOfToday()->toDateString(),
                    scope: 'fleet',
                ));

                $rate = $view instanceof DailyKpisView ? $view->onTimeRate : null;

                return $rate !== null ? round($rate * 100, 1) : null;
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Efectividad de entrega sobre entregas cerradas (entregadas / (entregadas + fallidas)), 0–100.
     */
    private function deliveryEffectiveness(): ?float
    {
        try {
            $pct = $this->analytics->effectiveness()['pct'] ?? null;

            return is_numeric($pct) ? (float) $pct : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Costo por km de la flota propia en la ventana: suma de costos totales / suma de km de todos los
     * vehículos (centavos → moneda). Null si no hay km o no hay flota.
     */
    private function costPerKm(): ?float
    {
        try {
            return $this->remember('kpi:cost_per_km:'.$this->startOfToday()->toDateString(), function (): ?float {
                [$from, $to] = $this->window();

                $totalCents = 0;
                $totalKm = 0;
                foreach ($this->vehicleIds() as $vehicleId) {
                    $summary = $this->queries->ask(new GetVehicleCostSummary($vehicleId, $from, $to));
                    $row = $this->toRow($summary);
                    $totalCents += (int) ($row['total_cents'] ?? 0);
                    $totalKm += (int) ($row['kilometers'] ?? 0);
                }

                if ($totalKm <= 0) {
                    return null;
                }

                return round($totalCents / $totalKm / 100, 2);
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Ocupación de la flota: % de vehículos que tuvieron al menos una salida en la ventana (flota desplegada
     * sobre flota total). Null si no hay vehículos.
     */
    private function fleetUtilization(): ?float
    {
        try {
            return $this->remember('kpi:fleet_utilization:'.$this->startOfToday()->toDateString(), function (): ?float {
                [$from, $to] = $this->window();

                $total = 0;
                $deployed = 0;
                foreach ($this->vehicleIds() as $vehicleId) {
                    $total++;
                    $util = $this->queries->ask(new GetVehicleUtilization($vehicleId, $from, $to));
                    $row = $this->toRow($util);
                    if ((int) ($row['departures_count'] ?? 0) > 0) {
                        $deployed++;
                    }
                }

                if ($total <= 0) {
                    return null;
                }

                return round($deployed / $total * 100, 1);
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Rotación de stock: % de SKUs clasificados clase A (Pareto) sobre los SKUs con movimiento en la ventana.
     * Es una lectura de la concentración de la demanda (pocos SKUs mueven la mayor parte). Null si no hay datos.
     */
    private function stockTurnover(): ?float
    {
        try {
            return $this->remember('kpi:stock_turnover:'.$this->startOfToday()->toDateString(), function (): ?float {
                [$from, $to] = $this->window();

                $result = $this->queries->ask(new GetSkuVelocity(from: $from, to: $to));
                if (!is_iterable($result)) {
                    return null;
                }

                $total = 0;
                $classA = 0;
                foreach ($result as $item) {
                    $row = $this->toRow($item);
                    $total++;
                    if (($row['abc_class'] ?? null) === 'A') {
                        $classA++;
                    }
                }

                if ($total <= 0) {
                    return null;
                }

                return round($classA / $total * 100, 1);
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Ids de los vehículos de la flota propia (capados), para los KPIs transversales de flota. Tolerante.
     *
     * @return list<string>
     */
    private function vehicleIds(): array
    {
        $result = $this->queries->ask(new ListVehicleProfiles);
        if (!is_iterable($result)) {
            return [];
        }

        $ids = [];
        foreach ($result as $item) {
            $row = $this->toRow($item);
            $id = $row['vehicle_id'] ?? null;
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
            if (count($ids) >= self::VEHICLE_CAP) {
                break;
            }
        }

        return $ids;
    }

    /**
     * Rango [from, to] en 'Y-m-d' de la ventana de los KPIs de período (hoy hacia atrás WINDOW_DAYS).
     *
     * @return array{0: string, 1: string}
     */
    private function window(): array
    {
        $to = $this->startOfToday();
        $from = $to->copy()->subDays(self::WINDOW_DAYS - 1);

        return [$from->toDateString(), $to->toDateString()];
    }

    /**
     * Normaliza un ReadModel a array primitivo (objeto con `toArray()` o array ya plano).
     *
     * @return array<string, mixed>
     */
    private function toRow(mixed $item): array
    {
        if (is_object($item) && method_exists($item, 'toArray')) {
            $out = $item->toArray();

            return is_array($out) ? $out : [];
        }

        return is_array($item) ? $item : [];
    }
}
