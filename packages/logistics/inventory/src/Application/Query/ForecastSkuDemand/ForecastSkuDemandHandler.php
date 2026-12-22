<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\ForecastSkuDemand;

use DateTimeImmutable;
use Logistics\Inventory\Application\ReadModel\SkuDemandForecastView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Inventory\Domain\Exception\InventoryException;
use Logistics\Inventory\Domain\Service\DemandForecaster;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Computa el PRONÓSTICO DE DEMANDA (C2) de un SKU: lee la serie diaria de salidas del read store (SQL) y la
 * pasa al servicio de dominio puro {@see DemandForecaster} (suavizado exponencial + densificación de huecos).
 *
 * La ventana es `windowDays` hacia atrás desde hoy (inclusive el día de hoy). La confianza del view es 'high'
 * cuando el pronóstico se fió del suavizado (suficientes días con salida) y 'low' cuando cayó a la media.
 *
 * @implements QueryHandler<ForecastSkuDemand, SkuDemandForecastView>
 */
final readonly class ForecastSkuDemandHandler implements QueryHandler
{
    public function __construct(
        private StockQueryStore $store,
        private DemandForecaster $forecaster,
    ) {}

    public function handle(Query $query): SkuDemandForecastView
    {
        assert($query instanceof ForecastSkuDemand);

        if ($query->windowDays < 1) {
            throw InventoryException::because('La ventana del pronóstico debe ser de al menos un día.');
        }

        // Ventana [hoy − (windowDays − 1), hoy], inclusiva por día: windowDays días contando el de hoy.
        $to = (new DateTimeImmutable('now'))->setTime(23, 59, 59);
        $from = $to->modify('-'.($query->windowDays - 1).' days')->setTime(0, 0, 0);

        $series = $this->store->dailyOutflow($query->sku, $query->nodeId, $from, $to);

        $alpha = $query->alpha ?? DemandForecaster::DEFAULT_ALPHA;

        // Estacionalidad semanal solo si se pide explícitamente; cualquier otro valor → SES simple. El propio
        // servicio cae a SES si la historia es rala, así que `method` del resultado puede diferir del pedido.
        $forecast = $query->method === DemandForecaster::METHOD_SEASONAL_WEEKLY
            ? $this->forecaster->forecastWeeklySeasonal($series, $from, $to, $alpha)
            : $this->forecaster->forecast($series, $from, $to, $alpha);

        $confidence = $forecast->observedDays >= DemandForecaster::DEFAULT_MIN_OBSERVED_DAYS ? 'high' : 'low';

        return new SkuDemandForecastView(
            sku: $query->sku,
            nodeId: $query->nodeId,
            avgDailyDemand: $forecast->avgDailyDemand,
            observedDays: $forecast->observedDays,
            windowDays: $query->windowDays,
            confidence: $confidence,
            method: $forecast->method,
            weeklyFactors: $forecast->weeklyFactors,
        );
    }
}
