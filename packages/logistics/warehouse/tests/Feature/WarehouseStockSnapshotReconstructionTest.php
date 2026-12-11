<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Snapshot\WarehouseStockSnapshotBuilder;

// Día de corte del snapshot base (15-nov), reutilizado en varios escenarios de reconstrucción.
const WSR_SNAPSHOT_CUTOFF = '2026-11-15';

/**
 * Reconstrucción del time-travel del gemelo 3D vía SNAPSHOTS diarios (W-030) y heatmap de antigüedad por SQL
 * (W-029). La ocupación a una fecha debe salir idéntica reconstruyéndola desde el snapshot más reciente + los
 * deltas posteriores que CRUZAN la fecha de corte. Corre contra logistics_test; skip sin PostgreSQL (el
 * snapshot agrega en SQL y la antigüedad usa funciones de ventana/DISTINCT ON).
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }

    Carbon::setTestNow('2026-12-10 12:00:00+00');

    $this->node = Str::uuid()->toString();
    $this->store = new EloquentWarehouseQueryStore;
    $this->builder = new WarehouseStockSnapshotBuilder;

    $this->locA = WarehouseLocationRecord::factory()->forNode($this->node)->create([
        'code' => 'A-01-01-A', 'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A',
        'pos_x' => 1.0, 'pos_y' => 1.0, 'pos_z' => 0.0,
    ])->getKey();

    $this->locB = WarehouseLocationRecord::factory()->forNode($this->node)->create([
        'code' => 'B-01-01-A', 'zone' => 'B', 'aisle' => '01', 'rack' => '01', 'bin' => 'A',
        'pos_x' => 2.0, 'pos_y' => 1.0, 'pos_z' => 0.0,
    ])->getKey();

    // locC neutraliza a 0 (entra 3 y sale 3): borde de saldo cero.
    $this->locC = WarehouseLocationRecord::factory()->forNode($this->node)->create([
        'code' => 'C-01-01-A', 'zone' => 'C', 'aisle' => '01', 'rack' => '01', 'bin' => 'A',
        'pos_x' => 3.0, 'pos_y' => 1.0, 'pos_z' => 0.0,
    ])->getKey();

    $move = function (string $locationId, string $sku, int $delta, string $reason, string $at): void {
        DB::table('warehouse_stock_movements')->insert([
            'id' => Str::uuid()->toString(),
            'location_stock_id' => Str::uuid()->toString(),
            'location_id' => $locationId,
            'node_id' => $this->node,
            'sku' => $sku,
            'delta' => $delta,
            'reason' => $reason,
            'occurred_at' => $at,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    };

    $move($this->locA, 'SKU-A', 10, 'putaway', '2026-11-01 10:00:00+00');
    $move($this->locA, 'SKU-A', -4, 'pick', '2026-11-20 10:00:00+00'); // cruza el corte Nov-15
    $move($this->locB, 'SKU-B', 5, 'putaway', '2026-12-08 10:00:00+00');
    $move($this->locC, 'SKU-C', 3, 'putaway', '2026-11-05 10:00:00+00');
    $move($this->locC, 'SKU-C', -3, 'pick', '2026-11-10 10:00:00+00');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

afterEach(function (): void {
    Carbon::setTestNow();
});

it('construye el snapshot diario con el saldo acumulado al cierre del día', function (): void {
    // Corte al 15-nov: locA conserva el ingreso de 10 (la salida del 20-nov aún no ocurrió); locC quedó en 0
    // (entró y salió antes del corte) → no se materializa; locB todavía sin stock.
    $written = $this->builder->snapshotNode($this->node, Carbon::parse(WSR_SNAPSHOT_CUTOFF));

    expect($written)->toBe(1);

    $rows = DB::table('warehouse_stock_snapshots')
        ->where('node_id', $this->node)
        ->where('snapshot_date', WSR_SNAPSHOT_CUTOFF)
        ->get()
        ->keyBy('location_id');

    expect($rows)->toHaveCount(1)
        ->and((int) $rows[$this->locA]->balance)->toBe(10);
});

it('es idempotente: reconstruir el mismo día no duplica ni cambia filas', function (): void {
    $this->builder->snapshotNode($this->node, Carbon::parse(WSR_SNAPSHOT_CUTOFF));
    $this->builder->snapshotNode($this->node, Carbon::parse(WSR_SNAPSHOT_CUTOFF));

    expect(DB::table('warehouse_stock_snapshots')->where('node_id', $this->node)->count())->toBe(1);
});

it('reconstruye la ocupación con un delta que cruza el corte del snapshot', function (): void {
    // Baseline al 15-nov; luego la salida del 20-nov queda del lado de los deltas posteriores.
    $this->builder->snapshotNode($this->node, Carbon::parse(WSR_SNAPSHOT_CUTOFF));

    $bins = collect($this->store->warehouseLayoutAt($this->node, '2026-11-21T00:00:00+00:00')['bins'])
        ->keyBy('location_id');

    // locA: 10 (snapshot) − 4 (delta posterior, 20-nov) = 6. locB sin stock aún. locC neutralizado.
    expect($bins[$this->locA]['occupied_qty'])->toBe(6)
        ->and($bins[$this->locA]['distinct_skus'])->toBe(1)
        ->and($bins[$this->locB]['occupied_qty'])->toBe(0)
        ->and($bins[$this->locB]['distinct_skus'])->toBe(0)
        ->and($bins[$this->locC]['occupied_qty'])->toBe(0)
        ->and($bins[$this->locC]['distinct_skus'])->toBe(0);
});

it('da el mismo resultado con snapshot que sin snapshot (ruta directa)', function (): void {
    // Sin snapshot: ruta directa sobre el ledger.
    $sinSnapshot = collect($this->store->warehouseLayoutAt($this->node, '2026-12-01T00:00:00+00:00')['bins'])
        ->keyBy('location_id')
        ->map(fn (array $b): array => ['q' => $b['occupied_qty'], 's' => $b['distinct_skus']]);

    // Con snapshot al 30-nov: snapshot + deltas posteriores debe coincidir exactamente.
    $this->builder->snapshotNode($this->node, Carbon::parse('2026-11-30'));
    $conSnapshot = collect($this->store->warehouseLayoutAt($this->node, '2026-12-01T00:00:00+00:00')['bins'])
        ->keyBy('location_id')
        ->map(fn (array $b): array => ['q' => $b['occupied_qty'], 's' => $b['distinct_skus']]);

    expect($conSnapshot->all())->toBe($sinSnapshot->all());
});

it('heatmap de antigüedad por SQL: lote parcial vigente y saldo cero sin fecha (W-029)', function (): void {
    $bins = collect($this->store->warehouseLayout($this->node)['bins'])->keyBy('location_id');

    // locA: el lote del 01-nov conserva unidades tras el despacho parcial → esa es su antigüedad.
    expect($bins[$this->locA]['oldest_stock_at'])->toStartWith('2026-11-01')
        // locC quedó en 0: sin stock vigente → sin fecha de antigüedad.
        ->and($bins[$this->locC]['oldest_stock_at'])->toBeNull()
        // locB tiene stock reciente del 08-dic.
        ->and($bins[$this->locB]['oldest_stock_at'])->toStartWith('2026-12-08');
});
