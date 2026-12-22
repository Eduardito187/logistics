<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\ReadModel;

use Logistics\FleetOps\Domain\ValueObject\FuelAnomaly;

/**
 * ReadModel de anomalías de combustible (C4): lista plana lista para el tablero/alerta, con el total y el
 * desglose por severidad. Primitivo puro; el cliente nunca ve objetos de dominio ni UUIDs crudos salvo los
 * ids de carga/vehículo (necesarios para ubicar la anomalía).
 */
final readonly class FuelAnomalyView
{
    /**
     * @param list<FuelAnomaly> $anomalies
     */
    public function __construct(
        public array $anomalies,
    ) {}

    /**
     * @return array{count: int, by_severity: array<string, int>, anomalies: list<array{vehicle_id: string, refuel_id: string|null, type: string, severity: string, reason: string, refueled_at: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'count' => count($this->anomalies),
            'by_severity' => $this->bySeverity(),
            'anomalies' => array_map(static fn (FuelAnomaly $anomaly): array => $anomaly->toArray(), $this->anomalies),
        ];
    }

    /**
     * Conteo por severidad en el orden canónico (solo las que aparecen).
     *
     * @return array<string, int>
     */
    public function bySeverity(): array
    {
        $counts = [];
        foreach (FuelAnomaly::SEVERITY_ORDER as $severity) {
            $n = count(array_filter($this->anomalies, static fn (FuelAnomaly $a): bool => $a->severity === $severity));
            if ($n > 0) {
                $counts[$severity] = $n;
            }
        }

        return $counts;
    }
}
