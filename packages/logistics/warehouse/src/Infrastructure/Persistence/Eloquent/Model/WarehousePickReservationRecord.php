<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de `warehouse_pick_reservations` (reservas de picking identificables, W-002/W-088). Las
 * marcas de tiempo se gestionan a mano (created_at / resolved_at), no por Eloquent.
 *
 * @property string             $id
 * @property string             $node_id
 * @property string             $location_id
 * @property string             $location_stock_id
 * @property string             $sku
 * @property ?string            $lot
 * @property ?string            $serial
 * @property int                $qty
 * @property string             $pick_ref
 * @property ?string            $order_ref
 * @property string             $status
 * @property ?DateTimeImmutable $expires_at
 * @property ?string            $actor_id
 * @property ?string            $actor_type
 * @property DateTimeImmutable  $created_at
 * @property ?DateTimeImmutable $resolved_at
 */
final class WarehousePickReservationRecord extends Model
{
    public $timestamps = false;

    protected $table = 'warehouse_pick_reservations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'qty' => 'integer',
        'expires_at' => 'immutable_datetime',
        'created_at' => 'immutable_datetime',
        'resolved_at' => 'immutable_datetime',
    ];
}
