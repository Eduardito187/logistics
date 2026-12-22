<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de `warehouse_slotting_applications` (B2): un reslot ya aplicado, con su clave de idempotencia
 * y su métrica de ahorro. Sin timestamps automáticos: `applied_at` se fija a mano.
 *
 * @property string            $id
 * @property string            $move_key
 * @property string            $node_id
 * @property string            $sku
 * @property string            $origin_location_id
 * @property string            $destination_location_id
 * @property int               $quantity
 * @property ?float            $distance_before_m
 * @property ?float            $distance_after_m
 * @property float             $gain_m
 * @property float             $confidence
 * @property string            $source
 * @property ?string           $ref
 * @property DateTimeImmutable $applied_at
 */
final class WarehouseSlottingApplicationRecord extends Model
{
    public $timestamps = false;

    protected $table = 'warehouse_slotting_applications';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'integer',
        'distance_before_m' => 'float',
        'distance_after_m' => 'float',
        'gain_m' => 'float',
        'confidence' => 'float',
        'applied_at' => 'immutable_datetime',
    ];
}
