<?php

declare(strict_types=1);

namespace App\Console\Commands\Perf;

use Illuminate\Console\Command;

/**
 * Base de los benchmarks de carga reproducibles (P1.1 del roadmap: validar "respuestas rápidas sobre
 * millones de registros con procesos transaccionales simultáneos").
 *
 * Todos los comandos `perf:bench-*` comparten:
 *  - La MARCA `perf-bench`: toda fila sembrada por estos comandos queda identificada por ella, para poder
 *    limpiarla después sin tocar datos reales (ver `--cleanup` en cada comando).
 *  - Siembra ADITIVA e IDEMPOTENTE "hasta N": se cuenta lo ya sembrado y solo se insertan las filas que
 *    falten para llegar a `--rows`, en tandas (chunks). Correrlo dos veces no duplica nada.
 *  - Medición de latencia con percentiles p50/p95/p99 (`hrtime`, nanosegundos) impresa en tabla.
 *  - Dry-run por defecto para las escrituras (siembra/limpieza): hace falta `--force` para tocar la base.
 *  - Veto en producción: un benchmark nunca siembra ni borra en producción.
 *
 * NO es lógica de negocio: es una herramienta de laboratorio. Por eso siembra por inserción masiva
 * (`DB::table()->insertOrIgnore()`), no por el dominio, y mide los caminos de lectura/throughput reales
 * resolviendo del contenedor los mismos contratos que usa la aplicación.
 */
abstract class PerfBenchCommand extends Command
{
    /** Marca de cada fila sembrada por los benchmarks: la ÚNICA llave de la limpieza. */
    protected const string MARKER = 'perf-bench';

    /** Tamaño de tanda de la siembra (acota filas por INSERT y memoria del proceso). */
    protected const int SEED_CHUNK = 1000;

    /**
     * Veta producción. Devuelve true si el comando debe abortar.
     */
    protected function guardEnvironment(): bool
    {
        if (app()->environment('production')) {
            $this->error($this->getName().' se niega a correr en producción.');

            return true;
        }

        return false;
    }

    /**
     * ¿Se pidió escribir de verdad? Las escrituras (siembra/limpieza) son dry-run sin `--force`.
     */
    protected function isForced(): bool
    {
        return $this->option('force') === true;
    }

    /**
     * Opción numérica acotada a [min, max]; un valor ilegible cae al default. Lee la opción cruda para
     * admitir tanto el string de la CLI como el int de una invocación por código (tests).
     */
    protected function intOption(string $key, int $default, int $min, int $max): int
    {
        $value = $this->option($key);
        $number = is_numeric($value) ? (int) $value : $default;

        return max($min, min($max, $number));
    }

    /**
     * Cronometra una operación y devuelve su duración en milisegundos (precisión de nanosegundos).
     */
    protected function measureMs(callable $operation): float
    {
        $start = hrtime(true);
        $operation();

        return (hrtime(true) - $start) / 1_000_000;
    }

    /**
     * Imprime la tabla de latencia (min/p50/p95/p99/max/promedio) de un conjunto de muestras en ms.
     *
     * @param list<float> $samplesMs
     */
    protected function renderLatency(string $title, array $samplesMs): void
    {
        if ($samplesMs === []) {
            $this->warn($title.': sin muestras.');

            return;
        }

        $stats = $this->percentiles($samplesMs);

        $this->newLine();
        $this->line('<info>'.$title.'</info>');
        $this->table(
            ['Muestras', 'min', 'p50', 'p95', 'p99', 'max', 'promedio'],
            [[
                (string) $stats['count'],
                $this->ms($stats['min']),
                $this->ms($stats['p50']),
                $this->ms($stats['p95']),
                $this->ms($stats['p99']),
                $this->ms($stats['max']),
                $this->ms($stats['avg']),
            ]],
        );
    }

    /**
     * Estadísticos de un conjunto de muestras (percentil por rango más cercano, RFC de uso común).
     *
     * @param  list<float>                                                                               $samplesMs
     * @return array{count: int, min: float, max: float, avg: float, p50: float, p95: float, p99: float}
     */
    protected function percentiles(array $samplesMs): array
    {
        $sorted = $samplesMs;
        sort($sorted);
        $count = count($sorted);

        return [
            'count' => $count,
            'min' => $sorted[0],
            'max' => $sorted[$count - 1],
            'avg' => array_sum($sorted) / $count,
            'p50' => $this->nearestRank($sorted, 50),
            'p95' => $this->nearestRank($sorted, 95),
            'p99' => $this->nearestRank($sorted, 99),
        ];
    }

    /**
     * Imprime el throughput de una fase de escritura/drenaje (filas y filas/segundo).
     */
    protected function renderThroughput(string $title, int $rows, float $elapsedMs): void
    {
        $perSecond = $elapsedMs > 0.0 ? $rows / ($elapsedMs / 1000) : 0.0;

        $this->newLine();
        $this->line('<info>'.$title.'</info>');
        $this->table(
            ['Filas', 'Tiempo total', 'Throughput'],
            [[
                (string) $rows,
                number_format($elapsedMs, 1).' ms',
                number_format($perSecond, 0).' filas/s',
            ]],
        );
    }

    /**
     * Normaliza una lista de valores de la base a strings no vacíos (los `pluck` devuelven `mixed`).
     *
     * @param  array<array-key, mixed> $values
     * @return list<string>
     */
    protected function stringList(array $values): array
    {
        $list = [];
        foreach ($values as $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $list[] = (string) $value;
            }
        }

        return $list;
    }

    /**
     * Percentil por rango más cercano sobre una lista ascendente no vacía.
     *
     * @param list<float> $sorted
     */
    private function nearestRank(array $sorted, int $percentile): float
    {
        $count = count($sorted);
        $rank = (int) ceil(($percentile / 100) * $count);
        $index = max(1, min($count, $rank)) - 1;

        return $sorted[$index];
    }

    private function ms(float $value): string
    {
        return number_format($value, 3).' ms';
    }
}
