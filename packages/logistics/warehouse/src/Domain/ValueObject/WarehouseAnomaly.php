<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Anomalía detectada por REGLA sobre las métricas que ya existen (AI-002): algo "inusual" en un bin o zona
 * que el gemelo 3D / mapa resalta. Determinista y explicable: `type` dice qué clase de anomalía es,
 * `severity` cuán grave (orden fijo, {@see self::SEVERITY_ORDER}) y `reason` la explica en inglés con los
 * números reales. PHP puro, inmutable.
 *
 * `locationId` identifica el bin a pintar (el cliente nunca muestra el UUID: usa `code`); `zone`/`aisle`
 * ubican la anomalía para el lector. Para una anomalía de ZONA, `locationId` queda vacío y pesa `zone`.
 */
final readonly class WarehouseAnomaly
{
    /** Bin cuyo volumen usado supera su capacidad declarada. */
    public const string TYPE_OVER_CAPACITY = 'over_capacity';

    /** Ocupación muy por ENCIMA de la media del nodo (outlier alto por desviación estándar). */
    public const string TYPE_OCCUPANCY_OUTLIER_HIGH = 'occupancy_outlier_high';

    /** Ocupación muy por DEBAJO de la media teniendo stock (outlier bajo: espacio desaprovechado). */
    public const string TYPE_OCCUPANCY_OUTLIER_LOW = 'occupancy_outlier_low';

    /** Stock envejecido: la entrada más antigua supera el umbral de días. */
    public const string TYPE_STALE_STOCK = 'stale_stock';

    /** Bin con stock pero sin SKUs distintos contados (conteo inconsistente). */
    public const string TYPE_COUNT_MISMATCH = 'count_mismatch';

    /** Severidades de menor a mayor; el escáner ordena por este rango (desc) y luego por código. */
    public const array SEVERITY_ORDER = ['info', 'warning', 'serious', 'critical'];

    public function __construct(
        public string $locationId,
        public string $code,
        public string $zone,
        public ?string $aisle,
        public string $type,
        public string $severity,
        public string $reason,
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
}
