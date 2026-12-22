<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Query\ForecastSkuDemand\ForecastSkuDemand;
use Logistics\Inventory\Application\Query\ForecastSkuDemand\ForecastSkuDemandHandler;
use Logistics\Inventory\Application\ReadModel\SkuDemandForecastView;
use Logistics\Inventory\Domain\Contract\StockQueryStore;
use Logistics\Inventory\Domain\Exception\InventoryException;
use Logistics\Inventory\Domain\Service\DemandForecaster;

/**
 * Shape y confianza del PRONÓSTICO DE DEMANDA (C2). El handler lee la serie diaria del read store y la pasa
 * al servicio de dominio real; aquí el read store es un doble en memoria que fabrica una serie dentro del
 * rango que el handler calcula, para no depender de SQL ni del reloj.
 */

/**
 * StockQueryStore falso: `dailyOutflow` genera `$days` días contiguos con salida `$qty` TERMINANDO en `$to`
 * (el final de la ventana que calcula el handler); el resto del contrato no se ejercita aquí. Al anclarlos al
 * final de la ventana, si la ventana mide `$days` queda totalmente cubierta y el suavizado da exactamente `$qty`.
 */
function fakeForecastStore(int $days, int $qty): StockQueryStore
{
    return new class($days, $qty) implements StockQueryStore
    {
        public function __construct(private int $days, private int $qty) {}

        public function dailyOutflow(string $sku, ?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            $series = [];
            $cursor = $to->setTime(0, 0, 0)->modify('-'.($this->days - 1).' days');
            for ($i = 0; $i < $this->days; $i++) {
                $series[] = ['day' => $cursor->format('Y-m-d H:i:s'), 'qty' => $this->qty];
                $cursor = $cursor->modify('+1 day');
            }

            return $series;
        }

        public function onHandByOwner(string $warehouseId, string $sku, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): array
        {
            return [];
        }

        public function lots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function countLots(?string $warehouseId = null, ?string $sku = null, ?string $ownerPartyId = null, ?string $fulfillmentMode = null): int
        {
            return 0;
        }

        public function availableToPromise(string $warehouseId, string $sku, ?string $ownerPartyId = null): int
        {
            return 0;
        }

        public function lotsForPicking(string $warehouseId, string $sku, string $strategy = 'fefo', ?string $ownerPartyId = null, int $limit = 100): array
        {
            return [];
        }

        public function logicalOnHandByWarehouse(string $warehouseId, int $limit = 1000, ?string $afterSku = null): array
        {
            return [];
        }

        public function velocity(?string $warehouseId, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 500): array
        {
            return [];
        }

        public function inventorySummary(?string $warehouseId = null): array
        {
            return ['skus' => 0, 'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'value_cents' => 0, 'currency' => 'BOB'];
        }
    };
}

it('devuelve confianza alta cuando hay suficientes días con salida', function (): void {
    // Ventana de 10 días cubierta por 10 días de salida 4 → suavizado exacto 4.0.
    $handler = new ForecastSkuDemandHandler(fakeForecastStore(10, 4), new DemandForecaster);

    $view = $handler->handle(new ForecastSkuDemand('DIS-FC-1', 'node-1', 10));

    expect($view)->toBeInstanceOf(SkuDemandForecastView::class)
        ->and($view->sku)->toBe('DIS-FC-1')
        ->and($view->nodeId)->toBe('node-1')
        ->and($view->windowDays)->toBe(10)
        ->and($view->observedDays)->toBe(10)
        ->and($view->confidence)->toBe('high')
        ->and($view->avgDailyDemand)->toBe(4.0);
});

it('marca confianza baja cuando hay pocos días con salida', function (): void {
    $handler = new ForecastSkuDemandHandler(fakeForecastStore(2, 4), new DemandForecaster);

    $view = $handler->handle(new ForecastSkuDemand('DIS-FC-2', null, 30));

    expect($view->confidence)->toBe('low')
        ->and($view->observedDays)->toBe(2)
        ->and($view->nodeId)->toBeNull();
});

it('expone toArray con claves primitivas', function (): void {
    // Ventana de 45 días cubierta por 45 días de salida 4 → suavizado exacto 4.0; valida el paso del windowDays.
    $handler = new ForecastSkuDemandHandler(fakeForecastStore(45, 4), new DemandForecaster);

    $array = $handler->handle(new ForecastSkuDemand('DIS-FC-3', 'node-9', 45))->toArray();

    expect($array)->toBe([
        'sku' => 'DIS-FC-3',
        'node_id' => 'node-9',
        'avg_daily_demand' => 4.0,
        'observed_days' => 45,
        'window_days' => 45,
        'confidence' => 'high',
    ]);
});

it('rechaza una ventana de menos de un día', function (): void {
    $handler = new ForecastSkuDemandHandler(fakeForecastStore(10, 4), new DemandForecaster);

    expect(fn (): mixed => $handler->handle(new ForecastSkuDemand('DIS-FC-4', null, 0)))
        ->toThrow(InventoryException::class);
});
