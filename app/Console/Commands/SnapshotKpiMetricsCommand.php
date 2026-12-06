<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Kpi\KpiSnapshots;
use App\Support\Kpi\KpiValues;
use Illuminate\Console\Command;
use Throwable;

/**
 * Toma la FOTO HISTÓRICA diaria de los KPIs del catálogo (OLA V / F9): una fila por KPI y día en
 * `cockpit_metric_snapshots`, bajo claves `kpi.<code>` (ver {@see KpiSnapshots}). Da la serie histórica y
 * el delta meta↔ayer del tablero. Idempotente: re-ejecutar el mismo día ACTUALIZA la fila (no duplica).
 *
 * Solo persiste los KPIs con valor (null = fuente ausente en este entorno; no se guarda una foto falsa). Lo
 * agenda el scheduler a última hora del día (ver routes/console.php). Degrada con gracia.
 *
 * Uso: php artisan kpi:snapshot
 */
final class SnapshotKpiMetricsCommand extends Command
{
    protected $signature = 'kpi:snapshot {--date= : Fecha ISO (YYYY-MM-DD) de la foto; por defecto hoy}';

    protected $description = 'Guarda la foto diaria de los KPIs del catálogo para la serie histórica y el delta.';

    public function handle(KpiValues $values, KpiSnapshots $snapshots): int
    {
        $dateOption = $this->option('date');
        $capturedOn = is_string($dateOption) && trim($dateOption) !== '' ? trim($dateOption) : now()->toDateString();

        try {
            $written = 0;
            $skipped = 0;
            foreach ($values->all() as $code => $value) {
                if ($value === null) {
                    $skipped++;

                    continue;
                }

                if ($snapshots->write($code, $value, $capturedOn)) {
                    $written++;
                }
            }

            $this->info("Foto de {$written} KPI(s) guardada para {$capturedOn} ({$skipped} sin dato).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->warn('No se pudo guardar la foto de KPIs: '.$e->getMessage());

            // Degradación elegante: no revienta el scheduler si la tabla no existe todavía.
            return self::SUCCESS;
        }
    }
}
