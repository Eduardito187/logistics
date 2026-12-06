<?php

declare(strict_types=1);

namespace App\Support\Kpi;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lectura/escritura de la SERIE HISTÓRICA de los KPIs del catálogo (OLA V / F9). Reusa la tabla
 * `cockpit_metric_snapshots` (una fila por métrica y día) de la Torre de Control, bajo claves namespaced
 * `kpi.<code>` para no chocar con las métricas del pulso. Idempotente por (clave, fecha).
 *
 * IMPORTANTE — la columna `value` es un entero (bigInteger). Para no perder los decimales de los
 * porcentajes y del costo por km, el valor se guarda ESCALADO por {@see SCALE} (×100) y se vuelve a su
 * escala real al leerlo. El delta vs el día anterior se calcula en la unidad de presentación del KPI.
 */
final class KpiSnapshots
{
    /** Prefijo de clave de los snapshots de KPI dentro de `cockpit_metric_snapshots`. */
    public const KEY_PREFIX = 'kpi.';

    /** Escala fija de persistencia: el valor se guarda × SCALE y se divide al leer (2 decimales). */
    public const SCALE = 100;

    /**
     * Guarda (o actualiza) la foto del día de un KPI. Devuelve true si escribió. Tolerante: si la tabla no
     * existe todavía, no revienta y devuelve false.
     */
    public function write(string $code, float $value, string $capturedOn): bool
    {
        try {
            DB::table('cockpit_metric_snapshots')->updateOrInsert(
                ['metric_key' => self::KEY_PREFIX.$code, 'captured_on' => $capturedOn],
                ['value' => (int) round($value * self::SCALE), 'updated_at' => now(), 'created_at' => now()],
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Último valor REAL (des-escalado) de un KPI en una foto ANTERIOR a `before` (por defecto hoy), o null si
     * no hay línea base. Tolerante.
     */
    public function priorValue(string $code, ?string $before = null): ?float
    {
        $before ??= now()->startOfDay()->toDateString();

        try {
            $row = DB::table('cockpit_metric_snapshots')
                ->where('metric_key', self::KEY_PREFIX.$code)
                ->where('captured_on', '<', $before)
                ->orderByDesc('captured_on')
                ->first(['value']);

            if ($row === null) {
                return null;
            }

            return (float) $row->value / self::SCALE;
        } catch (Throwable) {
            return null;
        }
    }
}
