<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentBinCapacityReader;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentLiquidationQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentCycleCountRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentNodeLayoutRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentProductBarcodeRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentValuedReentryRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLiquidationRepository;

/**
 * Cobertura de la capa Infrastructure del WMS (repos Eloquent de escritura, ReadStores y sus mappers) que
 * estaba a 0%. Cada caso guarda un agregado de dominio contra la base real (logistics_test con PostGIS) y lo
 * recupera, asertando que los campos vuelven idénticos (round-trip por el mapper), más el camino "no
 * encontrado" (→ null). UUID v7 válidos en todo id, como manda la regla.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (logistics_test).');
    }
});

// --- EloquentCycleCountRepository + CycleCountMapper ---

it('CycleCountRepository guarda y recupera el conteo con su delta derivado', function (): void {
    $repo = new EloquentCycleCountRepository;
    $nodeId = Uuid::generate()->value;
    $locationId = WarehouseLocationId::generate();
    $id = $repo->nextIdentity();

    $count = CycleCount::record($id, $nodeId, $locationId, 'SKU-7', 10, 8, 'user-3', new DateTimeImmutable('2026-12-10T09:00:00+00:00'));
    $repo->save($count);

    $found = $repo->findById($id);

    expect($found)->not->toBeNull()
        ->and($found->id()->toString())->toBe($id->toString())
        ->and($found->nodeId())->toBe($nodeId)
        ->and($found->locationId()->toString())->toBe($locationId->toString())
        ->and($found->sku())->toBe('SKU-7')
        ->and($found->systemQuantity())->toBe(10)
        ->and($found->countedQuantity())->toBe(8)
        ->and($found->delta())->toBe(-2)
        ->and($found->countedBy())->toBe('user-3')
        // Mismo instante al recuperar (la comparación es por timestamp para no depender de la zona de sesión).
        ->and($found->countedAt()->getTimestamp())->toBe((new DateTimeImmutable('2026-12-10T09:00:00+00:00'))->getTimestamp());
});

it('CycleCountRepository devuelve null para un id inexistente', function (): void {
    expect((new EloquentCycleCountRepository)->findById(CycleCountId::generate()))->toBeNull();
});

// --- EloquentNodeLayoutRepository + NodeLayoutMapper ---

it('NodeLayoutRepository guarda y recupera el layout (dimensiones en metros y punto de salida)', function (): void {
    $repo = new EloquentNodeLayoutRepository;
    $nodeId = Uuid::generate()->value;

    $repo->save(NodeLayout::of($nodeId, 30.0, 20.0, 8.0, 1.5, 2.5));

    $found = $repo->findByNode($nodeId);

    expect($found)->not->toBeNull()
        ->and($found->nodeId)->toBe($nodeId)
        ->and($found->width)->toBe(30.0)
        ->and($found->depth)->toBe(20.0)
        ->and($found->height)->toBe(8.0)
        ->and($found->exitX)->toBe(1.5)
        ->and($found->exitY)->toBe(2.5)
        ->and($found->hasExit())->toBeTrue();
});

it('NodeLayoutRepository hace upsert por nodo y devuelve null si no hay layout', function (): void {
    $repo = new EloquentNodeLayoutRepository;
    $nodeId = Uuid::generate()->value;

    $repo->save(NodeLayout::of($nodeId, 10.0, 10.0, 5.0));
    $repo->save(NodeLayout::of($nodeId, 12.0, 11.0, 6.0));

    expect($repo->findByNode($nodeId)->width)->toBe(12.0)
        ->and($repo->findByNode(Uuid::generate()->value))->toBeNull();
});

// --- EloquentProductBarcodeRepository + ProductBarcodeMapper ---

it('ProductBarcodeRepository guarda y recupera por código normalizado (mayúsculas)', function (): void {
    $repo = new EloquentProductBarcodeRepository;
    $nodeId = Uuid::generate()->value;
    $id = $repo->nextIdentity();

    $repo->save(ProductBarcode::register($id, 'abc-123', 'DIS-9', $nodeId));

    // El código se guarda en mayúsculas; la búsqueda también normaliza la caja de lo escaneado.
    $found = $repo->findByBarcode('abc-123');

    expect($found)->not->toBeNull()
        ->and($found->id()->toString())->toBe($id->toString())
        ->and($found->barcode())->toBe('ABC-123')
        ->and($found->sku())->toBe('DIS-9')
        ->and($found->nodeId())->toBe($nodeId)
        ->and($repo->findByBarcode('ABC-123')->sku())->toBe('DIS-9');
});

it('ProductBarcodeRepository devuelve null para un código no mapeado', function (): void {
    expect((new EloquentProductBarcodeRepository)->findByBarcode('NO-EXISTE-0000'))->toBeNull();
});

// --- EloquentValuedReentryRepository + ValuedReentryMapper ---

it('ValuedReentryRepository guarda y recupera el reingreso con su valuación', function (): void {
    $repo = new EloquentValuedReentryRepository;
    $nodeId = Uuid::generate()->value;
    $id = $repo->nextIdentity();

    // 0.7 × 150.00 = 105.00 (centavos enteros).
    $valuation = AssetValuation::of('damaged', ValuationFactor::ofBasisPoints(7000), Money::of(15000, 'BOB'));
    $repo->save(ValuedReentry::record($id, $nodeId, 'SKU-9', 3, $valuation, 'service_return', 'SR-100', new DateTimeImmutable('2026-12-05T08:00:00+00:00')));

    $found = $repo->findById($id);

    expect($found)->not->toBeNull()
        ->and($found->nodeId())->toBe($nodeId)
        ->and($found->sku())->toBe('SKU-9')
        ->and($found->quantity())->toBe(3)
        ->and($found->valuation()->conditionCode)->toBe('damaged')
        ->and($found->valuation()->factor->basisPoints)->toBe(7000)
        ->and($found->valuation()->baseValue->cents)->toBe(15000)
        ->and($found->adjustedValue()->cents)->toBe(10500)
        ->and($found->status())->toBe(ValuedReentryStatus::Pending)
        ->and($found->liquidationId())->toBeNull();
});

it('ValuedReentryRepository resuelve existsForSource, el pendiente por nodo/período y null si falta', function (): void {
    $repo = new EloquentValuedReentryRepository;
    $nodeId = Uuid::generate()->value;
    $valuation = AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(5000), Money::of(20000, 'BOB'));

    $repo->save(ValuedReentry::record($repo->nextIdentity(), $nodeId, 'SKU-A', 1, $valuation, 'service_order', 'SO-1', new DateTimeImmutable('2026-12-10T10:00:00+00:00')));

    expect($repo->existsForSource('service_order', 'SO-1', 'SKU-A'))->toBeTrue()
        ->and($repo->existsForSource('service_order', 'SO-1', 'SKU-X'))->toBeFalse()
        ->and($repo->findById(ValuedReentryId::generate()))->toBeNull();

    $pending = $repo->findPendingByNodeAndPeriod($nodeId, '2026-12-01', '2026-12-31');
    expect($pending)->toHaveCount(1)
        ->and($pending[0]->sku())->toBe('SKU-A');

    // Fuera del rango de fechas no devuelve nada.
    expect($repo->findPendingByNodeAndPeriod($nodeId, '2026-11-01', '2026-11-30'))->toBe([]);
});

// --- EloquentWarehouseLiquidationRepository + EloquentLiquidationQueryStore ---

it('LiquidationRepository + QueryStore guardan y leen la liquidación y sus reingresos', function (): void {
    $reentryRepo = new EloquentValuedReentryRepository;
    $liqRepo = new EloquentWarehouseLiquidationRepository;
    $queryStore = new EloquentLiquidationQueryStore;
    $nodeId = Uuid::generate()->value;

    // Dos reingresos pendientes del mismo nodo; se persisten antes de consumirlos.
    $a = ValuedReentry::record($reentryRepo->nextIdentity(), $nodeId, 'SKU-1', 1, AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(5000), Money::of(20000, 'BOB')), 'service_order', 'SO-1', new DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    $b = ValuedReentry::record($reentryRepo->nextIdentity(), $nodeId, 'SKU-2', 1, AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(8000), Money::of(10000, 'BOB')), 'service_order', 'SO-2', new DateTimeImmutable('2026-12-02T10:00:00+00:00'));
    $reentryRepo->save($a);
    $reentryRepo->save($b);

    $liqId = $liqRepo->nextIdentity();
    $liquidation = WarehouseLiquidation::consume($liqId, $nodeId, 'LIQ-2026-12', '2026-12-01', '2026-12-31', [$a, $b], new DateTimeImmutable('2026-12-31T23:59:59+00:00'));
    $liqRepo->save($liquidation);
    // Al consumir, los reingresos quedaron atados a la liquidación: se repersisten.
    $reentryRepo->save($a);
    $reentryRepo->save($b);

    // Round-trip del agregado liquidación (0.5×200 + 0.8×100 = 180.00 → 18000 centavos).
    $found = $liqRepo->findById($liqId);
    expect($found)->not->toBeNull()
        ->and($found->reference())->toBe('LIQ-2026-12')
        ->and($found->itemCount())->toBe(2)
        ->and($found->total()->cents)->toBe(18000)
        ->and($liqRepo->referenceExists($nodeId, 'LIQ-2026-12'))->toBeTrue()
        ->and($liqRepo->referenceExists($nodeId, 'NO-EXISTE'))->toBeFalse()
        ->and($liqRepo->findById(WarehouseLiquidationId::generate()))->toBeNull();

    // Lado de lectura (SQL): cabecera por nodo, por id y reingresos consumidos.
    $list = $queryStore->liquidations($nodeId);
    expect($list)->toHaveCount(1)
        ->and($list[0]['reference'])->toBe('LIQ-2026-12')
        ->and($list[0]['total_value_cents'])->toBe(18000);

    $one = $queryStore->liquidation($liqId->toString());
    expect($one['item_count'])->toBe(2)
        ->and($queryStore->liquidation(Uuid::generate()->value))->toBeNull();

    $reentries = $queryStore->reentriesForLiquidation($liqId->toString());
    expect($reentries)->toHaveCount(2)
        ->and($reentries[0]['sku'])->toBe('SKU-1')
        ->and($reentries[0]['adjusted_value_cents'])->toBe(10000);
});

// --- EloquentBinCapacityReader ---

it('BinCapacityReader devuelve la capacidad declarada y la carga ocupada del catálogo', function (): void {
    $reader = new EloquentBinCapacityReader;
    $nodeId = Uuid::generate()->value;
    $locationId = WarehouseLocationId::generate()->toString();

    DB::table('warehouse_locations')->insert([
        'id' => $locationId,
        'node_id' => $nodeId,
        'code' => 'A-01-01-A',
        'zone' => 'A',
        'aisle' => '01',
        'rack' => '01',
        'bin' => 'A',
        'active' => true,
        'max_weight_kg' => 500.0,
        'max_volume_m3' => 2.0,
    ]);
    DB::table('warehouse_location_inventory')->insert([
        'id' => Uuid::generate()->value,
        'node_id' => $nodeId,
        'location_id' => $locationId,
        'sku' => 'SKU-BIN',
        'quantity' => 4,
    ]);
    // Producto del catálogo con peso y dimensiones: 2 kg y 0.001 m³ unitario (10×10×10 cm).
    DB::table('commerce_products')->insert([
        'id' => Uuid::generate()->value,
        'canonical_sku' => 'SKU-BIN',
        'name' => 'Microondas (SKU-BIN)',
        'status' => 'published',
        'weight_kg' => 2.0,
        'length_cm' => 10.0,
        'width_cm' => 10.0,
        'height_cm' => 10.0,
    ]);

    $load = $reader->loadFor($locationId);

    expect($load->maxWeightKg)->toBe(500.0)
        ->and($load->maxVolumeM3)->toBe(2.0)
        ->and($load->usedWeightKg)->toBe(8.0)       // 4 × 2 kg
        ->and($load->usedVolumeM3)->toBe(0.004)     // 4 × 0.001 m³
        ->and($load->hasDeclaredCapacity())->toBeTrue();
});

it('BinCapacityReader sin capacidad declarada no calcula carga (invariante no aplica)', function (): void {
    $reader = new EloquentBinCapacityReader;
    $locationId = WarehouseLocationId::generate()->toString();

    DB::table('warehouse_locations')->insert([
        'id' => $locationId,
        'node_id' => Uuid::generate()->value,
        'code' => 'B-02-02-B',
        'zone' => 'B',
        'aisle' => '02',
        'rack' => '02',
        'bin' => 'B',
        'active' => true,
    ]);

    $load = $reader->loadFor($locationId);

    expect($load->maxWeightKg)->toBeNull()
        ->and($load->maxVolumeM3)->toBeNull()
        ->and($load->usedWeightKg)->toBe(0.0)
        ->and($load->hasDeclaredCapacity())->toBeFalse();
});
