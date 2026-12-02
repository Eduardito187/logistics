<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseValuedReentryRecordFactory;

/**
 * Modelo Eloquent de `warehouse_valued_reentries` (reingreso valorizado a bodega).
 *
 * `occurred_at` NO se castea a datetime: se guarda/lee como texto con offset explícito desde el mapper, para
 * evitar el corrimiento de zona horaria del cast de Eloquent sobre columnas timestamptz.
 *
 * @property string  $id
 * @property string  $node_id
 * @property string  $sku
 * @property int     $quantity
 * @property string  $condition_code
 * @property int     $factor_bp
 * @property int     $base_value_cents
 * @property int     $adjusted_value_cents
 * @property string  $currency
 * @property string  $source_type
 * @property string  $source_reference
 * @property string  $status
 * @property ?string $liquidation_id
 * @property string  $occurred_at
 */
final class WarehouseValuedReentryRecord extends Model
{
    /** @use HasFactory<WarehouseValuedReentryRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_valued_reentries';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'integer',
        'factor_bp' => 'integer',
        'base_value_cents' => 'integer',
        'adjusted_value_cents' => 'integer',
    ];

    protected static function newFactory(): WarehouseValuedReentryRecordFactory
    {
        return WarehouseValuedReentryRecordFactory::new();
    }
}
