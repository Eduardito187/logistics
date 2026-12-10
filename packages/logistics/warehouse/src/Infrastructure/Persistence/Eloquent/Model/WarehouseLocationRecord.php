<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseLocationRecordFactory;

/**
 * Modelo Eloquent de `warehouse_locations`. Detalle de infraestructura: nunca cruza a Domain.
 *
 * La PK es un UUID v7 en texto (no autoincremental): el id lo genera el dominio.
 *
 * @property string      $id
 * @property string      $node_id
 * @property string      $code
 * @property string      $zone
 * @property string|null $aisle
 * @property string|null $rack
 * @property string|null $bin
 * @property bool        $active
 * @property string      $kind
 * @property string|null $pos_x
 * @property string|null $pos_y
 * @property string|null $pos_z
 * @property string|null $dim_w
 * @property string|null $dim_d
 * @property string|null $dim_h
 * @property string|null $max_weight_kg
 * @property string|null $max_volume_m3
 * @property int|null    $level
 */
final class WarehouseLocationRecord extends Model
{
    /** @use HasFactory<WarehouseLocationRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_locations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'active' => 'boolean',
    ];

    protected static function newFactory(): WarehouseLocationRecordFactory
    {
        return WarehouseLocationRecordFactory::new();
    }
}
