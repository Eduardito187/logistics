<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\AutoSlottingPlanView;
use Logistics\Warehouse\Application\Query\GetWarehouseAnomalies\WarehouseAnomaliesView;
use Logistics\Warehouse\Application\Query\GetWarehouseNarration\WarehouseNarrationView;
use Logistics\Warehouse\Application\Query\Scene\SceneBinView;
use Logistics\Warehouse\Application\Query\SimulateAisleCongestion\AisleCongestionView;
use Logistics\Warehouse\Application\ReadModel\ValuedReentryView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationDetailView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationView;
use Logistics\Warehouse\Domain\Event\CycleCountRecorded;
use Logistics\Warehouse\Domain\Event\LocationGeometryAssigned;
use Logistics\Warehouse\Domain\Event\PickReservationOpened;
use Logistics\Warehouse\Domain\Event\PickReservationResolved;
use Logistics\Warehouse\Domain\Event\WarehouseLiquidationConfirmed;
use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\NarrationStop;
use Logistics\Warehouse\Domain\ValueObject\PlannedBin;
use Logistics\Warehouse\Domain\ValueObject\RankedBin;
use Logistics\Warehouse\Domain\ValueObject\SlottingMove;
use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

/**
 * Cobertura de ReadModels/vistas de lectura, value objects del slotting y eventos de dominio que aún estaban
 * a 0%. Todo PHP puro: no toca base, Laravel ni sockets; solo fija la forma primitiva (el contrato que leen la
 * API y el gemelo 3D) y la carga/nombre de cada evento. UUID v7 válidos para los ids, como manda la regla.
 */
const COV_NODE = '0190a0b0-0000-7000-8000-00000000c0a1';
const COV_LOC = '0190a0b0-0000-7000-8000-00000000c0b2';

// --- ReadModel views (Application) ---

it('ValuedReentryView hace round-trip fila → toArray (importes en centavos enteros)', function (): void {
    $row = [
        'id' => COV_LOC, 'sku' => 'SKU-9', 'quantity' => 3, 'condition_code' => 'DAMAGED',
        'factor_bp' => 7000, 'base_value_cents' => 150000, 'adjusted_value_cents' => 105000,
        'currency' => 'BOB', 'source_type' => 'service_return', 'source_reference' => 'SR-100',
    ];

    expect(ValuedReentryView::fromRow($row)->toArray())->toBe($row);
});

it('WarehouseLiquidationDetailView anida la cabecera y sus reingresos', function (): void {
    $liquidation = new WarehouseLiquidationView(
        COV_LOC, COV_NODE, 'LIQ-2026-01', '2026-01-01', '2026-01-31', 'open', 1, 105000, 'BOB', null,
    );
    $reentry = new ValuedReentryView(COV_LOC, 'SKU-9', 3, 'DAMAGED', 7000, 150000, 105000, 'BOB', 'service_return', 'SR-100');

    $array = (new WarehouseLiquidationDetailView($liquidation, [$reentry]))->toArray();

    expect($array['liquidation'])->toBe($liquidation->toArray())
        ->and($array['reentries'])->toHaveCount(1)
        ->and($array['reentries'][0])->toBe($reentry->toArray());
});

it('AutoSlottingPlanView cuenta los movimientos y redondea distancias a un decimal (nunca UUID visible al usuario)', function (): void {
    $move = new SlottingMove(
        'SKU-1', 'Microondas 20L (SKU-1)', 'A',
        COV_LOC, 'C-09-01-A', 'C · 09 · 01 · A', 18.37,
        COV_NODE, 'A-01-01-A', 'A · 01 · 01 · A', 2.55,
        15.8, 'high-rotation moved closer to the exit',
    );

    $array = (new AutoSlottingPlanView(COV_NODE, [$move]))->toArray();

    expect($array['node_id'])->toBe(COV_NODE)
        ->and($array['count'])->toBe(1)
        ->and($array['moves'][0]['sku'])->toBe('SKU-1')
        ->and($array['moves'][0]['from']['distance_m'])->toBe(18.4)
        ->and($array['moves'][0]['to']['distance_m'])->toBe(2.6)
        ->and($array['moves'][0]['gain_m'])->toBe(15.8);
});

it('WarehouseAnomaliesView lista plana con el motivo legible y severityRank ordena', function (): void {
    $anomaly = new WarehouseAnomaly(COV_LOC, 'A-01-01-A', 'A', '01', WarehouseAnomaly::TYPE_OVER_CAPACITY, 'critical', 'used volume exceeds declared capacity');

    $array = (new WarehouseAnomaliesView(COV_NODE, [$anomaly]))->toArray();

    expect($array['count'])->toBe(1)
        ->and($array['anomalies'][0]['type'])->toBe('over_capacity')
        ->and($array['anomalies'][0]['code'])->toBe('A-01-01-A')
        ->and($anomaly->severityRank())->toBe(3)
        ->and((new WarehouseAnomaly('', 'Z', 'Z', null, WarehouseAnomaly::TYPE_STALE_STOCK, 'unknown', 'r'))->severityRank())->toBe(0);
});

it('WarehouseNarrationView ordena las paradas con clave de plantilla y params reales', function (): void {
    $stop = new NarrationStop(
        1, 'aisle', 'A · 01', [COV_LOC], 'warehouse.tour.aisle_title',
        [['key' => 'warehouse.tour.aisle_load', 'params' => ['count' => 12]]],
    );

    $array = (new WarehouseNarrationView(COV_NODE, [$stop]))->toArray();

    expect($array['count'])->toBe(1)
        ->and($array['stops'][0]['order'])->toBe(1)
        ->and($array['stops'][0]['title_key'])->toBe('warehouse.tour.aisle_title')
        ->and($array['stops'][0]['location_ids'])->toBe([COV_LOC])
        ->and($array['stops'][0]['bullets'][0]['params'])->toBe(['count' => 12]);
});

it('AisleCongestionView marca siempre la estimación y pinta pasillos y muelle', function (): void {
    $aisle = new AisleCongestionEstimate('01', 'morning', 42.0, 6, 7.0, AisleCongestionEstimate::LEVEL_HIGH);
    $dock = new AisleCongestionEstimate('DOCK', 'morning', 10.0, 2, 5.0, AisleCongestionEstimate::LEVEL_MODERATE);

    $array = (new AisleCongestionView(COV_NODE, [$aisle], [$dock]))->toArray();

    expect($array['estimate'])->toBeTrue()
        ->and($array['aisles'][0]['level'])->toBe('high')
        ->and($array['aisles'][0]['congestion_index'])->toBe(7.0)
        ->and($array['dock'][0]['aisle'])->toBe('DOCK');
});

it('SceneBinView usa claves cortas y el producto principal como etiqueta (nunca "bulto")', function (): void {
    $array = (new SceneBinView(COV_LOC, 'A-01-01-A', 'Microondas 20L (SKU-1)', 1.5, 2.0, 0.0, 1.0, 1.2, 1.5, '#ff0000', 2, 0.8, 3, 4))->toArray();

    expect($array)->toBe([
        'i' => COV_LOC, 'lbl' => 'A-01-01-A', 'top' => 'Microondas 20L (SKU-1)',
        'x' => 1.5, 'y' => 2.0, 'z' => 0.0, 'w' => 1.0, 'd' => 1.2, 'h' => 1.5,
        'c' => '#ff0000', 'b' => 2, 'o' => 0.8, 'cx' => 3, 'cy' => 4,
    ]);
});

// --- Value objects del slotting (Domain) ---

it('PlannedBin lleva código legible, ruta y geometría en metros', function (): void {
    $bin = new PlannedBin('A-01-01-A', LocationPath::of('A', '01', '01', 'A'), BinGeometry::of(1.0, 2.0, 0.0, 1.0, 1.2, 1.5));

    expect($bin->code)->toBe('A-01-01-A')
        ->and($bin->path->label())->toBe('A · 01 · 01 · A')
        ->and($bin->geometry->containsVolumeM3())->toBe(1.0 * 1.2 * 1.5);
});

it('RankedBin guarda puntaje y razón legible del slotting', function (): void {
    $ranked = new RankedBin(COV_LOC, 'A-01-01-A', 'A · 01 · 01 · A', 87.5, 'closest free bin to the exit');

    expect($ranked->score)->toBe(87.5)
        ->and($ranked->code)->toBe('A-01-01-A')
        ->and($ranked->reason)->toBe('closest free bin to the exit');
});

// --- Eventos de dominio (nombre + carga) ---

it('PickReservationOpened expone nombre y carga completa', function (): void {
    $event = new PickReservationOpened(COV_LOC, COV_NODE, COV_LOC, COV_LOC, 'SKU-1', 5, 'PICK-1', 'ORD-1', 'LOT-9', 'SER-3', '2026-12-20T00:00:00+00:00');

    expect($event->eventName())->toBe('warehouse.pick_reservation_opened')
        ->and($event->aggregateId())->toBe(COV_LOC)
        ->and($event->payload())->toBe([
            'node_id' => COV_NODE, 'location_id' => COV_LOC, 'location_stock_id' => COV_LOC,
            'sku' => 'SKU-1', 'quantity' => 5, 'pick_ref' => 'PICK-1', 'order_ref' => 'ORD-1',
            'lot' => 'LOT-9', 'serial' => 'SER-3', 'expires_at' => '2026-12-20T00:00:00+00:00',
        ]);
});

it('PickReservationResolved distingue el desenlace en la carga', function (): void {
    $event = new PickReservationResolved(COV_LOC, COV_NODE, COV_LOC, 'SKU-1', 5, 'PICK-1', null, 'expired');

    expect($event->eventName())->toBe('warehouse.pick_reservation_resolved')
        ->and($event->payload()['resolution'])->toBe('expired')
        ->and($event->payload()['order_ref'])->toBeNull();
});

it('CycleCountRecorded graba el conteo físico vs sistema con su delta', function (): void {
    $event = new CycleCountRecorded(COV_LOC, COV_NODE, COV_LOC, 'SKU-1', 10, 8, -2, 'user-7');

    expect($event->eventName())->toBe('warehouse.cycle_count_recorded')
        ->and($event->payload())->toBe([
            'node_id' => COV_NODE, 'location_id' => COV_LOC, 'sku' => 'SKU-1',
            'system_quantity' => 10, 'counted_quantity' => 8, 'delta' => -2, 'counted_by' => 'user-7',
        ]);
});

it('LocationGeometryAssigned mapea posición y tamaño a claves de persistencia', function (): void {
    $event = new LocationGeometryAssigned(COV_LOC, COV_NODE, 'A-01-01-A', 1.0, 2.0, 0.0, 1.0, 1.2, 1.5, 500.0, 1.8);

    expect($event->eventName())->toBe('warehouse.location_geometry_assigned')
        ->and($event->payload())->toBe([
            'node_id' => COV_NODE, 'code' => 'A-01-01-A',
            'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.2, 'dim_h' => 1.5,
            'max_weight_kg' => 500.0, 'max_volume_m3' => 1.8,
        ]);
});

it('WarehouseLiquidationConfirmed es terminal y lleva solo la fecha de cierre', function (): void {
    $event = new WarehouseLiquidationConfirmed(COV_LOC, '2026-02-01T12:00:00+00:00');

    expect($event->eventName())->toBe('warehouse.liquidation_confirmed')
        ->and($event->payload())->toBe(['confirmed_at' => '2026-02-01T12:00:00+00:00']);
});
