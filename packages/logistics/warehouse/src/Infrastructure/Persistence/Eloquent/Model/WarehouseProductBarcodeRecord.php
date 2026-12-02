<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory\WarehouseProductBarcodeRecordFactory;

/**
 * Modelo Eloquent de `warehouse_product_barcodes` (mapeo código de barras → SKU).
 *
 * La PK es un UUID v7 en texto (no autoincremental): el id lo genera el dominio.
 *
 * @property string      $id
 * @property string      $barcode
 * @property string      $sku
 * @property string|null $node_id
 */
final class WarehouseProductBarcodeRecord extends Model
{
    /** @use HasFactory<WarehouseProductBarcodeRecordFactory> */
    use HasFactory;

    protected $table = 'warehouse_product_barcodes';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected static function newFactory(): WarehouseProductBarcodeRecordFactory
    {
        return WarehouseProductBarcodeRecordFactory::new();
    }
}
