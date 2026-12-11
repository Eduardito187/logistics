<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseLocationInventoryRecordFactory;

/**
 * Modelo Eloquent de `warehouse_location_inventory` (cantidad vigente de un SKU en una ubicación).
 *
 * @property string             $id
 * @property string             $location_id
 * @property string             $node_id
 * @property string             $sku
 * @property ?string            $lot
 * @property ?string            $serial
 * @property ?DateTimeImmutable $expires_at
 * @property int                $quantity
 * @property int                $reserved
 */
final class WarehouseLocationInventoryRecord extends Model
{
    /** @use HasFactory<WarehouseLocationInventoryRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_location_inventory';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'integer',
        'reserved' => 'integer',
        'expires_at' => 'immutable_date',
    ];

    protected static function newFactory(): WarehouseLocationInventoryRecordFactory
    {
        return WarehouseLocationInventoryRecordFactory::new();
    }
}
