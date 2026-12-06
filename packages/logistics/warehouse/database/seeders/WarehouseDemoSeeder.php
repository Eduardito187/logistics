<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Database\Seeders;

use Illuminate\Database\Seeder;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseNodeLayoutRecord;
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

    /**
     * Geometría de demo (OLA VI, F11.1) por ubicación: posición (x,y,z) y tamaño del bin (w,d,h) en metros,
     * más la capacidad del bin. Da datos al visor 3D y al slotting. El punto de salida del layout está en el
     * origen (0,0), así los bins de la zona A (cerca del origen) quedan más cerca de la salida.
     *
     * @var array<string, array{pos_x: float, pos_y: float, pos_z: float, dim_w: float, dim_d: float, dim_h: float, max_weight_kg: float, max_volume_m3: float}>
     */
    private const GEOMETRY = [
        '01931000-0000-7000-8000-00000000e001' => ['pos_x' => 2.0, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.2, 'dim_h' => 1.5, 'max_weight_kg' => 300.0, 'max_volume_m3' => 1.8],
        '01931000-0000-7000-8000-00000000e002' => ['pos_x' => 2.0, 'pos_y' => 5.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.2, 'dim_h' => 1.5, 'max_weight_kg' => 300.0, 'max_volume_m3' => 1.8],
        '01931000-0000-7000-8000-00000000e003' => ['pos_x' => 12.0, 'pos_y' => 8.0, 'pos_z' => 0.0, 'dim_w' => 1.2, 'dim_d' => 1.2, 'dim_h' => 2.0, 'max_weight_kg' => 500.0, 'max_volume_m3' => 2.88],
        '01931000-0000-7000-8000-00000000e004' => ['pos_x' => 20.0, 'pos_y' => 20.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.0, 'dim_h' => 1.0, 'max_weight_kg' => 200.0, 'max_volume_m3' => 1.0],
    ];

    /** Envolvente de demo del almacén central (metros) con su punto de salida/muelle en el origen. */
    private const LAYOUT = ['width' => 40.0, 'depth' => 30.0, 'height' => 6.0, 'exit_x' => 0.0, 'exit_y' => 0.0];

    public function run(): void
    {
        foreach (self::LOCATIONS as $location) {
            $geometry = self::GEOMETRY[$location['id']];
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
                ] + $geometry,
            );

            // Geometría (OLA VI): se reasigna aunque la ubicación ya exista de un run previo (idempotente:
            // fija los mismos valores). firstOrCreate no la aplica a filas ya creadas antes de esta ola.
            WarehouseLocationRecord::query()->whereKey($location['id'])->update($geometry);
        }

        // Layout del nodo para el gemelo 3D (un layout por nodo; upsert idempotente).
        WarehouseNodeLayoutRecord::query()->updateOrCreate(
            ['node_id' => self::CENTRAL_WAREHOUSE],
            self::LAYOUT,
        );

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
