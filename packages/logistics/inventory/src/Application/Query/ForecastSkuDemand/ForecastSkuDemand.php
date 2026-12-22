<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\Query\ForecastSkuDemand;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el PRONÓSTICO DE DEMANDA (C2) de un SKU: demanda diaria estimada por suavizado exponencial sobre las
 * salidas reales de una ventana reciente.
 *
 * - `sku`: SKU a pronosticar (1:1 con el catálogo; no es UUID).
 * - `nodeId`: almacén/nodo opcional (`warehouse_id ≡ node_id`); null = todos los nodos agregados.
 * - `windowDays`: tamaño de la ventana hacia atrás desde hoy (default 60 días).
 * - `alpha`: factor de suavizado del SES (0 < α ≤ 1); null = el default del {@see DemandForecaster}.
 * - `method`: 'seasonal_weekly' para superponer estacionalidad semanal (C2-evo); cualquier otro valor o null
 *   usa el suavizado exponencial simple (SES). La estacionalidad cae a SES automáticamente si hay poca
 *   historia, así que pedirla nunca empeora el resultado.
 *
 * Es LECTURA on-demand: el pronóstico se computa al vuelo desde el ledger, sin tabla ni proyección persistida.
 */
final readonly class ForecastSkuDemand implements Query
{
    public function __construct(
        public string $sku,
        public ?string $nodeId = null,
        public int $windowDays = 60,
        public ?float $alpha = null,
        public ?string $method = null,
    ) {}
}
