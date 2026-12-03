<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseCycleCountRecordFactory;

/**
 * Modelo Eloquent de `warehouse_cycle_counts` (historial de conteos cíclicos).
 *
 * `counted_at` NO se castea a datetime: se guarda/lee como texto con offset explícito desde el mapper, para
 * evitar el corrimiento de zona horaria del cast de Eloquent sobre columnas timestamptz.
 *
 * @property string  $id
 * @property string  $node_id
 * @property string  $location_id
 * @property string  $sku
 * @property int     $system_quantity
 * @property int     $counted_quantity
 * @property int     $delta
 * @property ?string $counted_by
 * @property string  $counted_at
 */
final class WarehouseCycleCountRecord extends Model
{
    /** @use HasFactory<WarehouseCycleCountRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_cycle_counts';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'system_quantity' => 'integer',
        'counted_quantity' => 'integer',
        'delta' => 'integer',
    ];

    protected static function newFactory(): WarehouseCycleCountRecordFactory
    {
        return WarehouseCycleCountRecordFactory::new();
    }
}
