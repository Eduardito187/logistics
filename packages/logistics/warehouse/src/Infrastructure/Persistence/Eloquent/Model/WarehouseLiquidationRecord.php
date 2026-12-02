<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseLiquidationRecordFactory;

/**
 * Modelo Eloquent de `warehouse_liquidations` (liquidación de bodega).
 *
 * `confirmed_at` NO se castea a datetime: texto con offset explícito desde el mapper (evita el corrimiento
 * del cast de Eloquent sobre timestamptz).
 *
 * @property string  $id
 * @property string  $node_id
 * @property string  $reference
 * @property string  $period_start
 * @property string  $period_end
 * @property string  $status
 * @property int     $item_count
 * @property int     $total_value_cents
 * @property string  $currency
 * @property ?string $confirmed_at
 */
final class WarehouseLiquidationRecord extends Model
{
    /** @use HasFactory<WarehouseLiquidationRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_liquidations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'item_count' => 'integer',
        'total_value_cents' => 'integer',
    ];

    protected static function newFactory(): WarehouseLiquidationRecordFactory
    {
        return WarehouseLiquidationRecordFactory::new();
    }
}
