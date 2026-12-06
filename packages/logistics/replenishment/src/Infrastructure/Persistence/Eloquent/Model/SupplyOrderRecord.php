<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Replenishment\Database\Factories\SupplyOrderFactory;

/**
 * Modelo Eloquent de la tabla `replenishment_supply_orders`. Detalle de infraestructura.
 *
 * La PK es un UUID en texto (lo genera el dominio). Las líneas se guardan como JSONB en la misma fila (son
 * value objects del agregado, no entidades consultables aparte).
 *
 * @property string                                  $id
 * @property string                                  $reference
 * @property string                                  $origin_node_id
 * @property string                                  $destination_node_id
 * @property list<array{sku: string, quantity: int}> $lines
 * @property string                                  $status
 */
final class SupplyOrderRecord extends Model
{
    /** @use HasFactory<SupplyOrderFactory> */
    use HasFactory;

    protected $table = 'replenishment_supply_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'lines' => 'array',
    ];

    protected static function newFactory(): SupplyOrderFactory
    {
        return SupplyOrderFactory::new();
    }
}
