<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Console;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Logistics\Inventory\Application\Query\ForecastSkuDemand\ForecastSkuDemand;
use Logistics\Inventory\Application\ReadModel\SkuDemandForecastView;
use Logistics\Inventory\Domain\Service\DemandForecaster;
use Logistics\Replenishment\Domain\Contract\DemandForecastStore;
use Logistics\Replenishment\Domain\Contract\ReorderRuleRepository;
use Logistics\Replenishment\Domain\ValueObject\DemandForecastSnapshot;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * RECÁLCULO Y PERSISTENCIA del pronóstico de demanda como READ MODEL (C2-evo). Recorre las reglas de punto de
 * reorden ACTIVAS (los pares SKU×nodo que interesan), le pide a inventory el pronóstico de cada una vía
 * QueryBus (suavizado exponencial o estacionalidad semanal según config), proyecta la demanda sobre el
 * horizonte (lead time) y UPSERTA una fila por SKU×nodo en `replenishment_demand_forecasts`. Así el admin
 * consulta el pronóstico sin recomputarlo en cada request.
 *
 * SIMULACIÓN por defecto (dry-run): solo `--force` persiste. `--node=` acota a un nodo destino. Idempotente:
 * recalcular pisa la fila anterior del mismo SKU×nodo (no acumula). El método (SES vs estacional) y los
 * parámetros salen de `config('replenishment.forecast.*')`; la estacionalidad cae a SES sola si falta historia.
 *
 * No habla con SAP ni con ningún sistema externo: solo lee el ledger (vía inventory) y escribe la proyección.
 */
final class RecomputeDemandForecastsCommand extends Command
{
    protected $signature = 'logistics:replenishment:recompute-forecasts
        {--force : Persiste de verdad (sin esto es dry-run/simulación)}
        {--node= : Solo las reglas de este nodo destino (uuid); vacío = todos}
        {--dry-run : Fuerza la simulación aunque se pase --force}';

    protected $description = 'Recalcula y persiste el pronóstico de demanda (read model) por SKU×nodo desde las reglas de reorden activas. Simulación por defecto; idempotente (upsert por SKU×nodo).';

    public function handle(
        QueryBus $queries,
        ReorderRuleRepository $rules,
        DemandForecastStore $store,
    ): int {
        $settings = $this->forecastSettings();

        $nodeOption = $this->option('node');
        $node = is_string($nodeOption) && trim($nodeOption) !== '' ? trim($nodeOption) : null;

        $apply = (bool) $this->option('force') && (bool) $this->option('dry-run') === false;

        $active = $rules->activeRules($node);
        if ($active === []) {
            $this->info('No hay reglas de reorden activas: nada que pronosticar.');

            return self::SUCCESS;
        }

        $method = $settings['seasonal']
            ? DemandForecaster::METHOD_SEASONAL_WEEKLY
            : DemandForecaster::METHOD_SES;

        // Un solo "ahora" para toda la corrida (determinismo de la proyección y un calculated_at coherente).
        $now = new DateTimeImmutable('now');

        $computed = 0;
        $persisted = 0;

        foreach ($active as $rule) {
            try {
                $view = $queries->ask(new ForecastSkuDemand(
                    $rule->sku,
                    $rule->nodeId,
                    $settings['window'],
                    $settings['alpha'],
                    $method,
                ));
            } catch (\Throwable $e) {
                $this->warn("  - {$rule->sku} @ {$rule->nodeId}: no se pudo pronosticar ({$e->getMessage()}); se omite.");

                continue;
            }

            if (!$view instanceof SkuDemandForecastView) {
                continue;
            }
            $computed++;

            [$estimated, $profile] = $this->project($view, $settings['horizon'], $now);

            $this->renderLine($view, $estimated, $apply);

            if ($apply) {
                $store->save(new DemandForecastSnapshot(
                    sku: $view->sku,
                    nodeId: $rule->nodeId,
                    windowDays: $view->windowDays,
                    horizonDays: $settings['horizon'],
                    avgDailyDemand: $view->avgDailyDemand,
                    estimatedDemand: $estimated,
                    confidence: $view->confidence,
                    method: $view->method,
                    observedDays: $view->observedDays,
                    weeklyProfile: $profile,
                    calculatedAt: $now,
                ));
                $persisted++;
            }
        }

        $this->info(($apply ? 'Corrida' : 'Simulación').": {$computed} pronóstico(s) calculado(s), {$persisted} persistido(s) (método {$method}).");

        if (!$apply) {
            $this->comment('Dry-run: no se persistió nada. Pasá --force para guardar el read model.');
        }

        return self::SUCCESS;
    }

    /**
     * Lee los parámetros del pronóstico de `config('replenishment.forecast.*')`, saneados. `seasonal` enciende
     * la estacionalidad semanal (default off → SES, comportamiento base); el resto son ventana/horizonte/alpha.
     *
     * @return array{window: int, horizon: int, alpha: float, seasonal: bool}
     */
    private function forecastSettings(): array
    {
        return [
            'window' => max(1, (int) config('replenishment.forecast.window_days', 60)),
            'horizon' => max(1, (int) config('replenishment.forecast.lead_time_days', 7)),
            'alpha' => (float) config('replenishment.forecast.alpha', 0.3),
            'seasonal' => (bool) config('replenishment.forecast.seasonal', false),
        ];
    }

    /**
     * Proyecta la demanda sobre el horizonte y, si hubo estacionalidad semanal, arma el perfil por día de la
     * semana. Para SES: `demanda_diaria · horizonte` y sin perfil. Para estacional: suma de la demanda esperada
     * `max(0, nivel + factor)` de los próximos `horizon` días (desde mañana), y el perfil ISO (1..7) para el admin.
     *
     * @return array{0: float, 1: array<int, float>|null}
     */
    private function project(SkuDemandForecastView $view, int $horizon, DateTimeImmutable $now): array
    {
        if ($view->method !== DemandForecaster::METHOD_SEASONAL_WEEKLY || $view->weeklyFactors === []) {
            return [round($view->avgDailyDemand * $horizon, 4), null];
        }

        // Perfil por día de la semana ISO (1=lunes..7=domingo): demanda esperada, nunca negativa.
        $profile = [];
        for ($iso = 1; $iso <= 7; $iso++) {
            $profile[$iso] = round(max(0.0, $view->avgDailyDemand + ($view->weeklyFactors[$iso] ?? 0.0)), 4);
        }

        // Proyección del horizonte: suma de la demanda esperada de los próximos $horizon días, desde mañana.
        $sum = 0.0;
        $cursor = $now->modify('+1 day');
        for ($i = 0; $i < $horizon; $i++) {
            $iso = (int) $cursor->format('N');
            $sum += $profile[$iso];
            $cursor = $cursor->modify('+1 day');
        }

        return [round($sum, 4), $profile];
    }

    /**
     * Imprime una línea del pronóstico calculado (persistido o simulado) de un SKU×nodo.
     */
    private function renderLine(SkuDemandForecastView $view, float $estimated, bool $apply): void
    {
        $verb = $apply ? 'Persiste' : 'Persistiría';
        $this->line(
            "  - {$view->sku} @ {$view->nodeId}: "
            .number_format($view->avgDailyDemand, 2).'/día (conf. '.$view->confidence.', '.$view->method.'); '
            ."{$verb} demanda estimada ".number_format($estimated, 2).'.',
        );
    }
}
