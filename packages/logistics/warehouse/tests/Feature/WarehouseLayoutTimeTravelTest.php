<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;

/**
 * Time-travel y heatmaps del gemelo 3D (frente A2): la ocupación se reconstruye desde el ledger
 * append-only `warehouse_stock_movements`, y el layout vigente expone la clase de rotación y la antigüedad
 * del stock. Corre contra logistics_test; skip sin PostgreSQL (el ledger agrega en SQL).
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }

    // Reloj fijo: la ventana de rotación (últimos 30 días) debe ser determinista entre corridas.
    Carbon::setTestNow('2026-12-10 12:00:00+00');

    $this->node = Str::uuid()->toString();
    $this->store = new EloquentWarehouseQueryStore;

    $this->locA = WarehouseLocationRecord::factory()->forNode($this->node)->create([
        'code' => 'A-01-01-A', 'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A',
        'pos_x' => 1.0, 'pos_y' => 1.0, 'pos_z' => 0.0,
    ])->getKey();

    $this->locB = WarehouseLocationRecord::factory()->forNode($this->node)->create([
        'code' => 'B-01-01-A', 'zone' => 'B', 'aisle' => '01', 'rack' => '01', 'bin' => 'A',
        'pos_x' => 2.0, 'pos_y' => 1.0, 'pos_z' => 0.0,
    ])->getKey();

    // Ledger: A recibe 10 el 01-nov y despacha 4 el 20-nov (salida reciente → rotación). B recibe 5 el 08-dic.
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
    $move($this->locA, 'SKU-A', -4, 'pick', '2026-11-20 10:00:00+00');
    $move($this->locB, 'SKU-B', 5, 'putaway', '2026-12-08 10:00:00+00');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

afterEach(function (): void {
    Carbon::setTestNow();
});

it('reconstruye la ocupación a una fecha pasada desde el ledger', function (): void {
    // Al 15-nov: A tiene solo el ingreso de 10 (la salida del 20-nov aún no ocurrió); B todavía sin stock.
    $bins = collect($this->store->warehouseLayoutAt($this->node, '2026-11-15T00:00:00+00:00')['bins'])
        ->keyBy('location_id');

    expect($bins[$this->locA]['occupied_qty'])->toBe(10)
        ->and($bins[$this->locA]['distinct_skus'])->toBe(1)
        ->and($bins[$this->locB]['occupied_qty'])->toBe(0)
        ->and($bins[$this->locB]['distinct_skus'])->toBe(0)
        // En modo histórico rotación/antigüedad/contenido quedan vacíos por decisión documentada.
        ->and($bins[$this->locA]['rotation_class'])->toBeNull()
        ->and($bins[$this->locA]['oldest_stock_at'])->toBeNull()
        ->and($bins[$this->locA]['contents'])->toBe([]);
});

it('reconstruye un instante posterior con la salida ya aplicada', function (): void {
    // Al 01-dic: A quedó en 6 (10 - 4); B aún sin stock (su ingreso es el 08-dic).
    $bins = collect($this->store->warehouseLayoutAt($this->node, '2026-12-01T00:00:00+00:00')['bins'])
        ->keyBy('location_id');

    expect($bins[$this->locA]['occupied_qty'])->toBe(6)
        ->and($bins[$this->locB]['occupied_qty'])->toBe(0);
});

it('expone rotación y antigüedad en el layout vigente', function (): void {
    $bins = collect($this->store->warehouseLayout($this->node)['bins'])->keyBy('location_id');

    // A es la única con salidas en los últimos 30 días → clase A; B sin salidas → sin clase.
    expect($bins[$this->locA]['rotation_class'])->toBe('A')
        ->and($bins[$this->locB]['rotation_class'])->toBeNull()
        // Antigüedad: el lote más viejo de A (01-nov) conserva unidades tras el despacho parcial.
        ->and($bins[$this->locA]['oldest_stock_at'])->toStartWith('2026-11-01');
});
