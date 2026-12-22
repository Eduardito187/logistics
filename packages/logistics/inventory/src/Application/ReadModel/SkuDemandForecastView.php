<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\ReadModel;

/**
 * Proyección del PRONÓSTICO DE DEMANDA (C2) de un SKU: demanda diaria estimada, días observados con salida,
 * tamaño de la ventana y nivel de confianza. Primitivos: no expone dominio.
 *
 * `confidence` es 'high' | 'low': 'high' cuando hubo suficientes días con salida en la ventana para fiarse
 * del suavizado; 'low' cuando la señal fue rala y el pronóstico cayó a la media simple del rango.
 *
 * `method` y `weeklyFactors` (C2-evo) son señales INTERNAS para el consumidor que persiste/usa el forecast
 * (la corrida de recálculo de reposición): `method` es el método realmente aplicado ('ses' | 'seasonal_weekly')
 * y `weeklyFactors` el desvío aditivo por día de la semana ISO (1=lunes..7=domingo) cuando hubo estacionalidad
 * (vacío para 'ses'). NO van en `toArray()` a propósito: el contrato primitivo de este read model se mantiene
 * estable (mismas seis claves de siempre) y estos extras se leen por propiedad desde el dominio consumidor.
 */
final readonly class SkuDemandForecastView
{
    /**
     * @param array<int, float> $weeklyFactors desvío aditivo por día de la semana ISO (1..7); vacío para SES
     */
    public function __construct(
        public string $sku,
        public ?string $nodeId,
        public float $avgDailyDemand,
        public int $observedDays,
        public int $windowDays,
        public string $confidence,
        public string $method = 'ses',
        public array $weeklyFactors = [],
    ) {}

    /**
     * @return array{sku: string, node_id: ?string, avg_daily_demand: float, observed_days: int, window_days: int, confidence: string}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'node_id' => $this->nodeId,
            'avg_daily_demand' => $this->avgDailyDemand,
            'observed_days' => $this->observedDays,
            'window_days' => $this->windowDays,
            'confidence' => $this->confidence,
        ];
    }
}
