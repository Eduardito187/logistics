<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Domain\ValueObject;

/**
 * Anomalía de COMBUSTIBLE detectada por REGLA (C4): algo "inusual" en la serie de cargas de un vehículo que
 * el supervisor debe revisar. Determinista y explicable, sin ML: `type` dice qué clase de anomalía es,
 * `severity` cuán grave (orden fijo, {@see self::SEVERITY_ORDER}) y `reason` la explica en inglés con los
 * números reales. PHP puro, inmutable.
 *
 * `vehicleId` es el vehículo afectado y `refuelId` la carga concreta que la dispara (null para una anomalía
 * que no se ata a una sola carga). `refueledAt` ubica la anomalía en el tiempo para ordenar y para el lector.
 */
final readonly class FuelAnomaly
{
    /** Rendimiento (km/l) del tramo fuera de ±zσ respecto a la media histórica del vehículo. */
    public const string TYPE_EFFICIENCY_OUTLIER = 'efficiency_outlier';

    /** Los litros cargados superan la capacidad declarada del tanque del vehículo. */
    public const string TYPE_TANK_CAPACITY_EXCEEDED = 'tank_capacity_exceeded';

    /** El odómetro retrocede entre cargas consecutivas (lectura imposible). */
    public const string TYPE_ODOMETER_ROLLBACK = 'odometer_rollback';

    /** Salto de odómetro absurdo (muy por encima del máximo razonable entre dos cargas). */
    public const string TYPE_ODOMETER_JUMP = 'odometer_jump';

    /** Dos cargas demasiado seguidas en el tiempo (posible duplicado o fraude). */
    public const string TYPE_RAPID_REFUEL = 'rapid_refuel';

    /** Severidades de menor a mayor; el escáner ordena por este rango (desc) y luego por fecha. */
    public const array SEVERITY_ORDER = ['info', 'warning', 'serious', 'critical'];

    public function __construct(
        public string $vehicleId,
        public ?string $refuelId,
        public string $type,
        public string $severity,
        public string $reason,
        public ?string $refueledAt,
    ) {}

    /**
     * Rango numérico de la severidad (mayor = más grave) para ordenar de forma determinista; una severidad
     * desconocida cae al piso (0).
     */
    public function severityRank(): int
    {
        $rank = array_search($this->severity, self::SEVERITY_ORDER, true);

        return $rank === false ? 0 : $rank;
    }

    /**
     * @return array{vehicle_id: string, refuel_id: string|null, type: string, severity: string, reason: string, refueled_at: string|null}
     */
    public function toArray(): array
    {
        return [
            'vehicle_id' => $this->vehicleId,
            'refuel_id' => $this->refuelId,
            'type' => $this->type,
            'severity' => $this->severity,
            'reason' => $this->reason,
            'refueled_at' => $this->refueledAt,
        ];
    }
}
