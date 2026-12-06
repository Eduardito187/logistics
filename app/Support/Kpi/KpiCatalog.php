<?php

declare(strict_types=1);

namespace App\Support\Kpi;

/**
 * Catálogo DECLARATIVO de los KPIs de la plataforma (OLA V / F9). Una sola fuente de verdad de QUÉ se mide,
 * su etiqueta, su unidad, su dirección de mejora y de qué read-service sale el valor real. No calcula: el
 * valor lo resuelve {@see KpiValues}, la meta vive en `settings` (clave `kpi.<code>.target`) y la
 * comparación la arma {@see KpiBoard}. Agregar un KPI = agregar una fila aquí + su resolver en KpiValues.
 */
final class KpiCatalog
{
    /**
     * Todos los KPIs del catálogo, en el orden de presentación.
     *
     * @return list<KpiDefinition>
     */
    public function all(): array
    {
        return [
            new KpiDefinition(
                code: 'on_time_rate',
                label: 'On-time delivery rate',
                unit: KpiDefinition::UNIT_PERCENT,
                direction: KpiDefinition::DIRECTION_HIGHER,
                source: 'shipments · GetDailyKpis.onTimeRate',
            ),
            new KpiDefinition(
                code: 'delivery_effectiveness',
                label: 'Delivery effectiveness',
                unit: KpiDefinition::UNIT_PERCENT,
                direction: KpiDefinition::DIRECTION_HIGHER,
                source: 'cockpit · AnalyticsBoard.effectiveness',
            ),
            new KpiDefinition(
                code: 'cost_per_km',
                label: 'Fleet cost per km',
                unit: KpiDefinition::UNIT_CURRENCY_PER_KM,
                direction: KpiDefinition::DIRECTION_LOWER,
                source: 'fleetops · GetVehicleCostSummary.costPerKmCents',
            ),
            new KpiDefinition(
                code: 'fleet_utilization',
                label: 'Fleet utilization',
                unit: KpiDefinition::UNIT_PERCENT,
                direction: KpiDefinition::DIRECTION_HIGHER,
                source: 'fleetops · GetVehicleUtilization (deployed share)',
            ),
            new KpiDefinition(
                code: 'stock_turnover',
                label: 'Stock turnover (class-A share)',
                unit: KpiDefinition::UNIT_PERCENT,
                direction: KpiDefinition::DIRECTION_HIGHER,
                source: 'inventory · GetSkuVelocity (ABC)',
            ),
        ];
    }

    /**
     * Busca una definición por su código, o null si no está en el catálogo.
     */
    public function find(string $code): ?KpiDefinition
    {
        foreach ($this->all() as $definition) {
            if ($definition->code === $code) {
                return $definition;
            }
        }

        return null;
    }
}
