<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Metrics\MetricsStore;
use App\Metrics\PrometheusFormatter;
use Illuminate\Console\Command;

/**
 * Presupuesto de error de SLO (D2 del Track D).
 *
 * Lee las métricas RED ya acumuladas en Valkey (App\Metrics\MetricsStore) y, contra los objetivos de
 * config('observability.slo'), calcula la disponibilidad, su presupuesto de error y la QUEMA (burn rate),
 * y el p95 de latencia por clase. Sale con código != 0 (alarma) si la quema supera el umbral o si el p95 de
 * alguna clase supera su objetivo. Pensado para el scheduler (un fallo de salida dispara la alerta) y para
 * la inspección manual.
 *
 *   disponibilidad = 1 − (5xx) / (totales − 4xx)
 *   presupuesto de error = 1 − objetivo        (p. ej. 0.1 % con objetivo 99.9 %)
 *   quema = tasa de error / presupuesto         (1× = se gasta el presupuesto en la ventana)
 *
 * Fail-open: si no hay datos suficientes (menos de `min_samples` requests válidos acumulados, o Valkey sin
 * contadores) el comando sale 0 e informa "sin datos". Con poca muestra la tasa de error no es significativa
 * y no debe disparar una alarma. No requiere red externa (solo Valkey, la misma instancia que ya usa la app).
 *
 * MATIZ (documentado): MetricsStore guarda contadores/histogramas MONÓTONOS acumulados (sin ventana). Por eso
 * este comando da una foto ACUMULADA (disponibilidad y p95 desde el último reset de contadores), no la quema
 * por ventana móvil que calcula Prometheus con rate() (ver docs/slo.md y .docker/observability/rules.yml, la
 * fuente de verdad del alerting por ventana). Es el health check local/CI-friendly que complementa a Prometheus.
 *
 * Snippet de schedule (routes/console.php) en el reporte del agente.
 */
final class SloBudgetCommand extends Command
{
    protected $signature = 'logistics:slo:budget
        {--json : Emite el resultado como una línea JSON en vez de una tabla}';

    protected $description = 'Calcula el presupuesto de error de SLO desde las métricas RED y sale !=0 si se está quemando por encima del umbral';

    /** Métodos HTTP de solo lectura (clasifican la latencia de la app como app_read). */
    private const READ_METHODS = ['GET', 'HEAD'];

    /** Métodos que no cuentan como escritura transaccional (ni lectura): no clasifican una clase de app. */
    private const NEUTRAL_METHODS = ['OPTIONS'];

    public function handle(MetricsStore $store): int
    {
        /** @var array{availability?: array{target?: float}, latency?: array<string, float>, burn_alert_threshold?: float, min_samples?: int} $slo */
        $slo = (array) config('observability.slo', []);

        $target = (float) (($slo['availability']['target'] ?? 0.999));
        $burnThreshold = (float) ($slo['burn_alert_threshold'] ?? 1.0);
        $minSamples = max(0, (int) ($slo['min_samples'] ?? 100));
        /** @var array<string, float> $latencyObjectives */
        $latencyObjectives = (array) ($slo['latency'] ?? []);

        $availability = $this->availability($store, $target, $burnThreshold, $minSamples);
        $latency = $this->latency($store, $latencyObjectives, $minSamples);

        $evaluated = $availability['evaluated'] || $latency['evaluated'];
        $alarms = [...$availability['alarms'], ...$latency['alarms']];

        return $this->report($availability, $latency, $evaluated, $alarms);
    }

    /**
     * Disponibilidad acumulada y quema del presupuesto desde el contador de requests.
     *
     * @return array{evaluated: bool, valid: int, errors: int, total: int, ratio: float, availability: float,
     *               budget: float, burn: float, target: float, alarms: list<string>}
     */
    private function availability(MetricsStore $store, float $target, float $burnThreshold, int $minSamples): array
    {
        $counters = $store->counters(MetricsStore::HTTP_REQUESTS);

        $total = 0;
        $clientErrors = 0;
        $serverErrors = 0;

        foreach ($counters as $series => $value) {
            $labels = MetricsStore::labels($series);
            // Serie del contador: route|method|status|gate. Sin status no se puede clasificar.
            if (!isset($labels[2])) {
                continue;
            }

            $status = $labels[2];
            $total += $value;

            if (str_starts_with($status, '4')) {
                $clientErrors += $value;
            } elseif (str_starts_with($status, '5')) {
                $serverErrors += $value;
            }
        }

        $valid = $total - $clientErrors;
        $budget = max(0.0, 1.0 - $target);
        $ratio = $valid > 0 ? $serverErrors / $valid : 0.0;
        $burn = $budget > 0.0 ? $ratio / $budget : 0.0;

        $evaluated = $valid >= $minSamples && $valid > 0;
        $alarms = [];

        if ($evaluated && $burn > $burnThreshold) {
            $alarms[] = sprintf(
                'disponibilidad %.4f (objetivo %.4f): quema del presupuesto %.2fx supera el umbral %.2fx (%d/%d requests válidos en 5xx).',
                1.0 - $ratio,
                $target,
                $burn,
                $burnThreshold,
                $serverErrors,
                $valid,
            );
        }

        return [
            'evaluated' => $evaluated,
            'valid' => $valid,
            'errors' => $serverErrors,
            'total' => $total,
            'ratio' => $ratio,
            'availability' => 1.0 - $ratio,
            'budget' => $budget,
            'burn' => $burn,
            'target' => $target,
            'alarms' => $alarms,
        ];
    }

    /**
     * p95 de latencia por clase de SLO desde el histograma de duración, y alarma si supera el objetivo.
     *
     * @param  array<string, float>                                                                                                                  $objectives
     * @return array{evaluated: bool, classes: array<string, array{p95: float, objective: float, count: int, breached: bool}>, alarms: list<string>}
     */
    private function latency(MetricsStore $store, array $objectives, int $minSamples): array
    {
        $histogram = $store->histogram(MetricsStore::HTTP_DURATION);

        // Acumular buckets y conteo por clase. buckets: le(string) => conteo (sin acumular).
        /** @var array<string, array{buckets: array<string, int>, count: int}> $byClass */
        $byClass = [];

        foreach ($histogram as $series => $entry) {
            $labels = MetricsStore::labels($series);
            // Serie del histograma: route|method|gate.
            if (!isset($labels[1], $labels[2])) {
                continue;
            }

            $class = $this->classOf($labels[1], $labels[2]);
            if ($class === null) {
                continue;
            }

            $byClass[$class] ??= ['buckets' => [], 'count' => 0];

            foreach ($entry['buckets'] as $bound => $count) {
                $key = (string) $bound;
                $byClass[$class]['buckets'][$key] = ($byClass[$class]['buckets'][$key] ?? 0) + $count;
                $byClass[$class]['count'] += $count;
            }
        }

        /** @var array<string, array{p95: float, objective: float, count: int, breached: bool}> $classes */
        $classes = [];
        $alarms = [];
        $evaluated = false;

        foreach ($objectives as $class => $objective) {
            $data = $byClass[$class] ?? ['buckets' => [], 'count' => 0];
            $count = $data['count'];

            if ($count < $minSamples || $count <= 0) {
                continue;
            }

            $evaluated = true;
            $p95 = $this->quantile(0.95, $data['buckets'], $count);
            $breached = $p95 > $objective;

            $classes[$class] = [
                'p95' => $p95,
                'objective' => $objective,
                'count' => $count,
                'breached' => $breached,
            ];

            if ($breached) {
                $alarms[] = sprintf(
                    'latencia %s: p95 %.3fs supera el objetivo %.3fs (%d muestras acumuladas).',
                    $class,
                    $p95,
                    $objective,
                    $count,
                );
            }
        }

        return ['evaluated' => $evaluated, 'classes' => $classes, 'alarms' => $alarms];
    }

    /**
     * Clase de SLO de un request por (método, puerta), o null si no tiene objetivo de latencia propio.
     */
    private function classOf(string $method, string $gate): ?string
    {
        $method = strtoupper($method);

        return match (true) {
            $gate === 'app' && in_array($method, self::READ_METHODS, true) => 'app_read',
            $gate === 'app' && !in_array($method, [...self::READ_METHODS, ...self::NEUTRAL_METHODS], true) => 'app_write',
            $gate === 'public' => 'tracking_public',
            $gate === 'admin' => 'admin',
            default => null,
        };
    }

    /**
     * Cuantil de un histograma por interpolación lineal dentro del bucket (como histogram_quantile de
     * Prometheus). Buckets SIN acumular, indexados por su límite `le`. Si el cuantil cae en el bucket +Inf,
     * devuelve el mayor límite finito (no se puede interpolar el infinito).
     *
     * @param array<string, int> $buckets
     */
    private function quantile(float $q, array $buckets, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        $rank = $q * $total;
        $cumulative = 0;
        $lowerBound = 0.0;
        $lastFinite = 0.0;

        foreach (MetricsStore::BUCKETS as $bound) {
            $lastFinite = $bound;
            $key = PrometheusFormatter::boundLabel($bound);
            $count = $buckets[$key] ?? 0;

            if ($count > 0 && $cumulative + $count >= $rank) {
                // El cuantil cae en este bucket: interpolar entre su límite inferior y el superior.
                return $lowerBound + ($bound - $lowerBound) * (($rank - $cumulative) / $count);
            }

            $cumulative += $count;
            $lowerBound = $bound;
        }

        // El cuantil cayó en el bucket +Inf (observaciones más lentas que 10 s): devolvemos el mayor finito.
        return $lastFinite;
    }

    /**
     * Imprime el resultado (tabla o JSON) y devuelve el código de salida.
     *
     * @param array{evaluated: bool, valid: int, errors: int, total: int, ratio: float, availability: float,
     *              budget: float, burn: float, target: float, alarms: list<string>} $availability
     * @param array{evaluated: bool, classes: array<string, array{p95: float, objective: float, count: int, breached: bool}>, alarms: list<string>} $latency
     * @param list<string>                                                                                                                          $alarms
     */
    private function report(array $availability, array $latency, bool $evaluated, array $alarms): int
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'availability' => $availability,
                'latency' => $latency,
                'evaluated' => $evaluated,
                'alarms' => $alarms,
            ], JSON_THROW_ON_ERROR));

            return $alarms === [] ? self::SUCCESS : self::FAILURE;
        }

        if (!$evaluated) {
            $this->info(sprintf(
                'SLO budget: sin datos suficientes (%d requests válidos acumulados). Fail-open: nada que evaluar.',
                $availability['valid'],
            ));

            return self::SUCCESS;
        }

        if ($availability['evaluated']) {
            $this->table(['SLO disponibilidad', 'Valor'], [
                ['Disponibilidad acumulada', sprintf('%.4f', $availability['availability'])],
                ['Objetivo', sprintf('%.4f', $availability['target'])],
                ['Presupuesto de error', sprintf('%.4f', $availability['budget'])],
                ['Quema (burn rate)', sprintf('%.2fx', $availability['burn'])],
                ['Requests válidos', (string) $availability['valid']],
                ['Requests 5xx', (string) $availability['errors']],
            ]);
        }

        if ($latency['classes'] !== []) {
            $rows = [];
            foreach ($latency['classes'] as $class => $data) {
                $rows[] = [
                    $class,
                    sprintf('%.3fs', $data['p95']),
                    sprintf('%.3fs', $data['objective']),
                    (string) $data['count'],
                    $data['breached'] ? 'SÍ' : 'no',
                ];
            }
            $this->table(['Clase latencia', 'p95', 'Objetivo', 'Muestras', '¿Supera?'], $rows);
        }

        if ($alarms === []) {
            $this->info('SLO dentro de presupuesto: ninguna señal de alarma.');

            return self::SUCCESS;
        }

        foreach ($alarms as $alarm) {
            $this->error($alarm);
        }

        return self::FAILURE;
    }
}
