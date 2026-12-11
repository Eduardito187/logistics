<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de `warehouse_stock_transfers` (cabecera de una transferencia de stock, W-004/W-089). Sin
 * timestamps automáticos: `occurred_at` se fija a mano.
 *
 * @property string            $id
 * @property string            $transfer_ref
 * @property string            $origin_location_id
 * @property string            $origin_node_id
 * @property string            $destination_location_id
 * @property string            $destination_node_id
 * @property string            $sku
 * @property ?string           $lot
 * @property ?string           $serial
 * @property int               $qty
 * @property ?string           $actor_id
 * @property ?string           $actor_type
 * @property DateTimeImmutable $occurred_at
 */
final class WarehouseStockTransferRecord extends Model
{
    public $timestamps = false;

    protected $table = 'warehouse_stock_transfers';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'qty' => 'integer',
        'occurred_at' => 'immutable_datetime',
    ];
}
