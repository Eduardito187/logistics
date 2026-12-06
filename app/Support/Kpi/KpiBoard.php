<?php

declare(strict_types=1);

namespace App\Support\Kpi;

use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Tablero meta↔real de los KPIs (OLA V / F9). Cruza, para cada KPI del {@see KpiCatalog}, el valor REAL
 * ({@see KpiValues}) con la META versionada del package `settings` (clave `kpi.<code>.target`) y la foto del
 * día anterior ({@see KpiSnapshots}) para el delta, y deriva el ESTADO (on_target / warning / off) y los
 * tonos de color. SOLO lectura y tolerante: una meta ausente deja el KPI sin comparación (status null); una
 * fuente caída deja el valor en null. NUNCA expone UUIDs.
 *
 * Forma de cada tarjeta (contrato con la UI y los tests):
 *   ['code','label','unit','direction','value','target','has_target','status','status_tone','delta','delta_tone','source'].
 */
final class KpiBoard
{
    /** Prefijo/sufijo de la clave de la meta de un KPI en `settings`. */
    private const TARGET_KEY_PREFIX = 'kpi.';

    private const TARGET_KEY_SUFFIX = '.target';

    public function __construct(
        private readonly KpiCatalog $catalog,
        private readonly KpiValues $values,
        private readonly KpiSnapshots $snapshots,
        private readonly QueryBus $queries,
    ) {}

    /**
     * Clave exacta de la meta de un KPI en el package `settings`.
     */
    public static function targetKey(string $code): string
    {
        return self::TARGET_KEY_PREFIX.$code.self::TARGET_KEY_SUFFIX;
    }

    /**
     * Tarjetas del tablero, una por KPI del catálogo.
     *
     * @return list<array{code: string, label: string, unit: string, direction: string, value: float|null, target: float|null, has_target: bool, status: string|null, status_tone: string, delta: float|null, delta_tone: string, source: string}>
     */
    public function cards(): array
    {
        $realValues = $this->values->all();

        $cards = [];
        foreach ($this->catalog->all() as $definition) {
            $value = $realValues[$definition->code] ?? null;
            $target = $this->target($definition->code);
            $status = self::status($definition->direction, $value, $target, $definition->warnPct);
            $prior = $this->snapshots->priorValue($definition->code);
            $delta = ($value !== null && $prior !== null) ? round($value - $prior, 2) : null;

            $cards[] = [
                'code' => $definition->code,
                'label' => $definition->label,
                'unit' => $definition->unit,
                'direction' => $definition->direction,
                'value' => $value,
                'target' => $target,
                'has_target' => $target !== null,
                'status' => $status,
                'status_tone' => self::statusTone($status),
                'delta' => $delta,
                'delta_tone' => self::deltaTone($definition->higherIsBetter(), $delta),
                'source' => $definition->source,
            ];
        }

        return $cards;
    }

    /**
     * Evalúa el estado meta↔real de un KPI. PURO y testeable (sin dependencias):
     *   - sin valor o sin meta → null (no hay comparación posible).
     *   - cumple la meta → 'on_target'.
     *   - no la cumple pero está dentro del margen `warnPct` → 'warning'.
     *   - fuera del margen → 'off'.
     *
     * La holgura se mide respecto de la meta en la dirección "mala": para 'higher' el piso tolerado es
     * `target · (1 − warnPct/100)`; para 'lower' el techo tolerado es `target · (1 + warnPct/100)`.
     */
    public static function status(string $direction, ?float $value, ?float $target, float $warnPct): ?string
    {
        if ($value === null || $target === null) {
            return null;
        }

        $margin = $warnPct / 100;

        if ($direction === KpiDefinition::DIRECTION_LOWER) {
            if ($value <= $target) {
                return 'on_target';
            }

            return $value <= $target * (1 + $margin) ? 'warning' : 'off';
        }

        // 'higher' por defecto: más es mejor.
        if ($value >= $target) {
            return 'on_target';
        }

        return $value >= $target * (1 - $margin) ? 'warning' : 'off';
    }

    /**
     * Meta numérica vigente de un KPI leída de `settings` (clave `kpi.<code>.target`, valor `{"target": …}`).
     * Null si no hay meta o la fuente falla. Tolerante.
     */
    private function target(string $code): ?float
    {
        try {
            $value = $this->queries->ask(new GetSettingQuery(self::targetKey($code)));
            if (!is_array($value)) {
                return null;
            }

            $target = $value['target'] ?? null;

            return is_numeric($target) ? (float) $target : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Color semántico del estado meta↔real. */
    private static function statusTone(?string $status): string
    {
        return match ($status) {
            'on_target' => 'positive',
            'warning' => 'warning',
            'off' => 'danger',
            default => 'neutral',
        };
    }

    /** Tono del delta vs ayer según si el movimiento MEJORA el KPI (dirección de mejora). */
    private static function deltaTone(bool $higherIsBetter, ?float $delta): string
    {
        if ($delta === null || $delta === 0.0) {
            return 'neutral';
        }

        $improved = $higherIsBetter ? $delta > 0 : $delta < 0;

        return $improved ? 'positive' : 'negative';
    }
}
