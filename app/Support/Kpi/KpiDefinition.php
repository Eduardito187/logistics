<?php

declare(strict_types=1);

namespace App\Support\Kpi;

/**
 * Definición DECLARATIVA de un KPI del catálogo (OLA V / F9 — catálogo de KPIs con metas versionadas).
 *
 * Es solo metadatos: NO calcula nada. El valor REAL lo resuelve {@see KpiValues}; la META se lee del package
 * `settings` (clave `kpi.<code>.target`); la comparación meta↔real la arma {@see KpiBoard}. Inmutable.
 *
 * - `direction`: hacia dónde "mejora" el indicador — 'higher' (más es mejor: cumplimiento, efectividad) o
 *   'lower' (menos es mejor: costo por km). Decide el color meta↔real y el tono del delta.
 * - `unit`: unidad de presentación — 'percent' (0–100 %) o 'currency_per_km' (moneda por km).
 * - `warnPct`: margen de tolerancia (en %) alrededor de la meta dentro del cual el estado es `warning` en vez
 *   de `off` (p. ej. 10 → hasta un 10 % peor que la meta todavía avisa en ámbar, no en rojo).
 */
final readonly class KpiDefinition
{
    public const DIRECTION_HIGHER = 'higher';

    public const DIRECTION_LOWER = 'lower';

    public const UNIT_PERCENT = 'percent';

    public const UNIT_CURRENCY_PER_KM = 'currency_per_km';

    public function __construct(
        public string $code,
        public string $label,
        public string $unit,
        public string $direction,
        public string $source,
        public float $warnPct = 10.0,
    ) {}

    /** Si "más es mejor" para este KPI (atajo legible para la evaluación y el tono del delta). */
    public function higherIsBetter(): bool
    {
        return $this->direction === self::DIRECTION_HIGHER;
    }
}
