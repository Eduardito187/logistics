<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Database\Seeders;

use Illuminate\Database\Seeder;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

/**
 * Seeder de demo del WMS propio: ubicaciones del almacén central y algunos SKUs ubicados con cantidad.
 *
 * Idempotente y UUID-estable (skill [[no-destructive-db-ops]]): `firstOrCreate` por id v7 fijo, así un
 * segundo run no duplica ni regenera ids. Usa el mismo node id de almacén central que InventoryDemoSeeder
 * para que en el admin el nodo resuelva a un nombre real. El integrador invoca este seeder desde el
 * DatabaseSeeder raíz.
 */
final class WarehouseDemoSeeder extends Seeder
{
    /** Almacén central de demo (node id estable, igual que InventoryDemoSeeder). */
    private const CENTRAL_WAREHOUSE = '01931000-0000-7000-8000-00000000c001';

    /**
     * Ubicaciones de demo con ids v7 estables. El código es único por nodo.
     *
     * @var list<array{id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool}>
     */
    private const LOCATIONS = [
        ['id' => '01931000-0000-7000-8000-00000000e001', 'code' => 'A-01-01-A', 'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'active' => true],
        ['id' => '01931000-0000-7000-8000-00000000e002', 'code' => 'A-01-02-B', 'zone' => 'A', 'aisle' => '01', 'rack' => '02', 'bin' => 'B', 'active' => true],
        ['id' => '01931000-0000-7000-8000-00000000e003', 'code' => 'B-02-01-A', 'zone' => 'B', 'aisle' => '02', 'rack' => '01', 'bin' => 'A', 'active' => true],
        ['id' => '01931000-0000-7000-8000-00000000e004', 'code' => 'C-03-01-C', 'zone' => 'C', 'aisle' => '03', 'rack' => '01', 'bin' => 'C', 'active' => false],
    ];

    /**
     * Inventario por ubicación de demo (ids estables). SKUs alineados con InventoryDemoSeeder.
     *
     * @var list<array{id: string, location_id: string, sku: string, quantity: int}>
     */
    private const INVENTORY = [
        ['id' => '01931000-0000-7000-8000-00000000f001', 'location_id' => '01931000-0000-7000-8000-00000000e001', 'sku' => 'DIS-WASH-900', 'quantity' => 80],
        ['id' => '01931000-0000-7000-8000-00000000f002', 'location_id' => '01931000-0000-7000-8000-00000000e002', 'sku' => 'DIS-WASH-900', 'quantity' => 40],
        ['id' => '01931000-0000-7000-8000-00000000f003', 'location_id' => '01931000-0000-7000-8000-00000000e002', 'sku' => 'DIS-MICRO-20', 'quantity' => 300],
        ['id' => '01931000-0000-7000-8000-00000000f004', 'location_id' => '01931000-0000-7000-8000-00000000e003', 'sku' => 'BEL-TV-55', 'quantity' => 40],
    ];

    /**
     * Mapeo de códigos de barras de producto (EAN-13) → SKU de demo. Mismos SKUs que el inventario, para
     * que el escaneo del código de barras del producto resuelva a algo ubicado. `barcode` ya normalizado.
     *
     * @var list<array{id: string, barcode: string, sku: string}>
     */
    private const BARCODES = [
        ['id' => '01931000-0000-7000-8000-0000000000b1', 'barcode' => '7501000000019', 'sku' => 'DIS-WASH-900'],
        ['id' => '01931000-0000-7000-8000-0000000000b2', 'barcode' => '7501000000026', 'sku' => 'DIS-MICRO-20'],
        ['id' => '01931000-0000-7000-8000-0000000000b3', 'barcode' => '7501000000033', 'sku' => 'BEL-TV-55'],
    ];

    public function run(): void
    {
        foreach (self::LOCATIONS as $location) {
            WarehouseLocationRecord::query()->firstOrCreate(
                ['id' => $location['id']],
                [
                    'node_id' => self::CENTRAL_WAREHOUSE,
                    'code' => $location['code'],
                    'zone' => $location['zone'],
                    'aisle' => $location['aisle'],
                    'rack' => $location['rack'],
                    'bin' => $location['bin'],
                    'active' => $location['active'],
                ],
            );
        }

        foreach (self::INVENTORY as $inventory) {
            WarehouseLocationInventoryRecord::query()->firstOrCreate(
                ['id' => $inventory['id']],
                [
                    'location_id' => $inventory['location_id'],
                    'node_id' => self::CENTRAL_WAREHOUSE,
                    'sku' => $inventory['sku'],
                    'quantity' => $inventory['quantity'],
                    'reserved' => 0,
                ],
            );
        }

        foreach (self::BARCODES as $barcode) {
            WarehouseProductBarcodeRecord::query()->firstOrCreate(
                ['id' => $barcode['id']],
                [
                    'barcode' => $barcode['barcode'],
                    'sku' => $barcode['sku'],
                    'node_id' => null,
                ],
            );
        }
    }
}
