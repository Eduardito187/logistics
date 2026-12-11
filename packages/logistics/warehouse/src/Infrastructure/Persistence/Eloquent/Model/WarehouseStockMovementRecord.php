<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Modelo Eloquent del ledger `warehouse_stock_movements` (append-only). Sin factory: se escribe solo por
 * el repositorio al ubicar/ajustar.
 *
 * @property string  $id
 * @property string  $location_stock_id
 * @property string  $location_id
 * @property string  $node_id
 * @property string  $sku
 * @property ?string $lot
 * @property ?string $serial
 * @property ?string $expires_at
 * @property int     $delta
 * @property string  $reason
 * @property ?string $ref
 * @property Carbon  $occurred_at
 */
final class WarehouseStockMovementRecord extends Model
{
    protected $table = 'warehouse_stock_movements';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'delta' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
