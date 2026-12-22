<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Modelo Eloquent de la tabla `replenishment_demand_forecasts` (read model del pronóstico de demanda, C2-evo).
 * Es una PROYECCIÓN que llena de forma idempotente el comando de recálculo; el admin solo la lee. No es un
 * agregado con ciclo de vida.
 *
 * `calculated_at` es timestamptz: se escribe con desplazamiento explícito (`$dateFormat` con P) para evitar el
 * corrimiento de +4 h que mete Eloquent al castear datetime sin offset (ver memoria del proyecto).
 *
 * @property string                 $id
 * @property string                 $sku
 * @property string                 $node_id
 * @property int                    $window_days
 * @property int                    $horizon_days
 * @property string                 $avg_daily_demand numeric (decimal:4) → string al leer
 * @property string                 $estimated_demand numeric (decimal:4) → string al leer
 * @property string                 $confidence
 * @property string                 $method
 * @property int                    $observed_days
 * @property array<int, float>|null $weekly_profile
 * @property Carbon                 $calculated_at
 */
final class DemandForecastRecord extends Model
{
    protected $table = 'replenishment_demand_forecasts';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /** timestamptz con offset explícito: evita el corrimiento +4 h al castear datetime. */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'window_days' => 'integer',
        'horizon_days' => 'integer',
        'avg_daily_demand' => 'decimal:4',
        'estimated_demand' => 'decimal:4',
        'observed_days' => 'integer',
        'weekly_profile' => 'array',
        'calculated_at' => 'datetime',
    ];
}
