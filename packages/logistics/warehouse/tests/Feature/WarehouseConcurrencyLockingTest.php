<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentLocationStockRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLocationRepository;

/**
 * Concurrencia del inventario por ubicación (Ola 0 P0 — W-001/W-033/W-060/W-075). Demuestra que:
 *  - la carga de stock dentro de una transacción pide `SELECT ... FOR UPDATE` (lock pesimista);
 *  - ese lock serializa dos escrituras concurrentes del mismo (ubicación, SKU) sin perder actualizaciones;
 *  - una carrera de alta (unicidad) sale como `WarehouseException` (RFC 7807 422), no como `PDOException` crudo.
 *
 * Corre contra PostgreSQL (base logistics_test): el comportamiento del lock y de la violación de unicidad
 * (SQLSTATE 23505, error 55P03 por `lock_timeout`) son de Postgres. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // Sin preparación común: cada caso siembra su propia fila con ids únicos (Str::uuid) para no colisionar.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('la carga de stock dentro de una transacción pide FOR UPDATE (lock pesimista)', function (): void {
    // El TransactionalCommandBus abre una transacción por dispatch; RefreshDatabase ya deja una abierta, así
    // que esto reproduce el contexto real de los handlers (transactionLevel > 0).
    expect(DB::connection()->transactionLevel())->toBeGreaterThan(0);

    $locationId = Str::uuid()->toString();
    $nodeId = Str::uuid()->toString();
    DB::table('warehouse_location_inventory')->insert([
        'id' => Str::uuid()->toString(),
        'location_id' => $locationId,
        'node_id' => $nodeId,
        'sku' => 'SKU-LOCK-1',
        'quantity' => 100,
        'reserved' => 7,
    ]);

    $repo = new EloquentLocationStockRepository;

    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();
    $stock = $repo->findByLocationAndSku(WarehouseLocationId::fromString($locationId), 'SKU-LOCK-1');
    $log = DB::connection()->getQueryLog();
    DB::connection()->disableQueryLog();

    $lastSelect = collect($log)
        ->pluck('query')
        ->first(static fn (string $sql): bool => str_contains($sql, 'warehouse_location_inventory'));

    expect($lastSelect)->not->toBeNull()
        ->and(strtolower((string) $lastSelect))->toContain('for update')
        // Y además mapea la fila correctamente (quantity/reserved del agregado).
        ->and($stock)->toBeInstanceOf(LocationStock::class)
        ->and($stock?->quantity())->toBe(100)
        ->and($stock?->reserved())->toBe(7);
});

it('el lock pesimista serializa dos reservas concurrentes sin perder actualizaciones', function (): void {
    // Dos conexiones independientes (sesiones Postgres distintas), fuera de la transacción de RefreshDatabase,
    // para simular dos workers reales compitiendo por la misma fila.
    $base = config('database.connections.'.config('database.default'));
    config(['database.connections.lock_a' => $base, 'database.connections.lock_b' => $base]);

    $a = DB::connection('lock_a');
    $b = DB::connection('lock_b');

    $id = Str::uuid()->toString();
    $locationId = Str::uuid()->toString();
    $sku = 'SKU-'.Str::upper(Str::random(8));

    $lockedRead = static fn ($conn) => $conn->table('warehouse_location_inventory')
        ->where('location_id', $locationId)
        ->where('sku', $sku)
        ->lockForUpdate()
        ->first();

    try {
        // Fila base committeada (autocommit): visible a ambas conexiones. reserved = 0.
        $a->table('warehouse_location_inventory')->insert([
            'id' => $id,
            'location_id' => $locationId,
            'node_id' => Str::uuid()->toString(),
            'sku' => $sku,
            'quantity' => 100,
            'reserved' => 0,
        ]);

        // Worker A: toma el lock de la fila y reserva 5, SIN confirmar todavía.
        $a->beginTransaction();
        $rowA = $lockedRead($a);
        $a->table('warehouse_location_inventory')
            ->where('id', $id)
            ->update(['reserved' => (int) $rowA->reserved + 5]);

        // Worker B: mientras A retiene el lock, no puede tomar la misma fila. Con `lock_timeout` corto
        // (SET LOCAL, acotado a la transacción) el intento falla de forma determinista (55P03): PRUEBA de que
        // el lock está retenido (sin lock, B leería reserved = 0 y pisaría la reserva de A → lost update).
        $b->beginTransaction();
        $b->statement("set local lock_timeout = '500ms'");
        $blocked = false;
        try {
            $lockedRead($b);
        } catch (QueryException) {
            $blocked = true;
        }
        $b->rollBack();
        expect($blocked)->toBeTrue();

        // A confirma su reserva.
        $a->commit();

        // B ya puede tomar el lock: lee reserved = 5 (no 0) y reserva otros 5 → 10. La suma se preserva.
        $b->beginTransaction();
        $b->statement("set local lock_timeout = '5s'");
        $rowB = $lockedRead($b);
        $b->table('warehouse_location_inventory')
            ->where('id', $id)
            ->update(['reserved' => (int) $rowB->reserved + 5]);
        $b->commit();

        $final = (int) $a->table('warehouse_location_inventory')->where('id', $id)->value('reserved');
        expect($final)->toBe(10);
    } finally {
        // Limpieza determinista: cerrar transacciones abiertas, borrar la fila committeada y soltar conexiones.
        foreach ([$a, $b] as $conn) {
            if ($conn->transactionLevel() > 0) {
                $conn->rollBack();
            }
        }
        $a->table('warehouse_location_inventory')->where('id', $id)->delete();
        DB::purge('lock_a');
        DB::purge('lock_b');
    }
});

it('una carrera de alta de ubicación (W-075) sale como WarehouseException, no PDOException', function (): void {
    $repo = new EloquentWarehouseLocationRepository;
    $nodeId = Str::uuid()->toString();

    // Dos agregados con el MISMO (node_id, code) pero ids distintos: emula dos altas que pasaron el chequeo
    // `codeExists` del handler y chocan contra el índice único. La segunda viola unicidad (SQLSTATE 23505).
    $first = WarehouseLocation::create(
        WarehouseLocationId::generate(),
        $nodeId,
        'A-01-03-B',
        LocationPath::of('A', '01', '03', 'B'),
    );
    $second = WarehouseLocation::create(
        WarehouseLocationId::generate(),
        $nodeId,
        'A-01-03-B',
        LocationPath::of('A', '01', '03', 'B'),
    );

    $repo->save($first);

    expect(fn () => $repo->save($second))->toThrow(WarehouseException::class);
});

it('una carrera de alta de inventario (W-001) sale como WarehouseException, no PDOException', function (): void {
    $repo = new EloquentLocationStockRepository;
    $locationId = WarehouseLocationId::generate();
    $nodeId = Str::uuid()->toString();

    // Dos agregados con el MISMO (location_id, sku) e ids distintos: emula dos put-away/locate concurrentes
    // que chocan contra el índice único `(location_id, sku)`.
    $first = LocationStock::locate(LocationStockId::generate(), $locationId, $nodeId, 'SKU-DUP-1', 5);
    $second = LocationStock::locate(LocationStockId::generate(), $locationId, $nodeId, 'SKU-DUP-1', 3);

    $repo->save($first);

    expect(fn () => $repo->save($second))->toThrow(WarehouseException::class);
});
