<?php

declare(strict_types=1);

namespace Logistics\Inventory\Domain\ValueObject;

use Logistics\Inventory\Domain\Service\DemandForecaster;

/**
 * Resultado del PRONÓSTICO DE DEMANDA (C2) de un SKU: dato puro e inmutable que el servicio de dominio
 * {@see DemandForecaster} produce a partir de la serie diaria de salidas.
 *
 * - `avgDailyDemand`: demanda diaria estimada (unidades/día). Es `smoothedLevel` cuando hay suficientes días
 *   con salida; si no, cae a la media simple del rango (ver el servicio). Base del punto de reorden dinámico.
 * - `smoothedLevel`: nivel final del suavizado exponencial simple (SES); informativo/trazable.
 * - `observedDays`: número de días del rango con salida > 0 (señal de confianza: pocos días = baja).
 * - `totalObserved`: total de unidades salidas en el rango (suma de la serie).
 * - `method`: método que produjo el resultado ('ses' simple o 'seasonal_weekly' con estacionalidad semanal);
 *   refleja el método REALMENTE usado (si la estacionalidad cayó a SES por señal rala, aquí dice 'ses').
 * - `weeklyFactors`: solo con 'seasonal_weekly'. Desvío ADITIVO por día de la semana ISO (1=lunes..7=domingo)
 *   respecto a la demanda diaria base; la demanda esperada de un día es `max(0, avgDailyDemand + factor)`.
 *   Vacío para 'ses'. Suman ~0 en la semana (solo redistribuyen la demanda, no la cambian en el total semanal).
 */
final readonly class DemandForecast
{
    /**
     * @param array<int, float> $weeklyFactors desvío aditivo por día de la semana ISO (1..7); vacío para SES
     */
    public function __construct(
        public float $avgDailyDemand,
        public float $smoothedLevel,
        public int $observedDays,
        public int $totalObserved,
        public string $method = 'ses',
        public array $weeklyFactors = [],
    ) {}
}
