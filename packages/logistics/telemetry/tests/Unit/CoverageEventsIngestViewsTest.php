<?php

declare(strict_types=1);

use Logistics\Telemetry\Application\Ingest\FlushReport;
use Logistics\Telemetry\Application\Ingest\IngestReceipt;
use Logistics\Telemetry\Application\ReadModel\ShipmentBreadcrumbsView;
use Logistics\Telemetry\Application\ReadModel\VehicleEtaView;
use Logistics\Telemetry\Domain\Event\VehicleDeviationStarted;
use Logistics\Telemetry\Domain\Event\VehiclePositionReported;
use Logistics\Telemetry\Domain\Event\VehicleRouteDeviated;
use Logistics\Telemetry\Domain\Event\VehicleSpeedingSustained;
use Logistics\Telemetry\Domain\ValueObject\StreetSegmentId;

/**
 * Cobertura de los eventos de dominio del contexto telemetry, el id tipado de segmento de calle, los
 * acuses de ingesta (FlushReport / IngestReceipt) y los modelos de lectura de migas de pan y ETA. Todo
 * PHP puro, sin base de datos; se usan coordenadas reales y distintas (nunca degeneradas).
 */

// --- Eventos de dominio ---

it('expone nombre y carga del reporte de posición del vehículo', function (): void {
    $event = new VehiclePositionReported('veh-1', -16.5, -68.15, 42.0, '2026-11-10T17:00:00+00:00', ['ship-a', 'ship-b']);

    expect($event->eventName())->toBe('telemetry.vehicle_position_reported')
        ->and($event->aggregateId())->toBe('veh-1')
        ->and($event->payload())->toBe([
            'vehicle_id' => 'veh-1',
            'lat' => -16.5,
            'lng' => -68.15,
            'speed_kph' => 42.0,
            'reported_at' => '2026-11-10T17:00:00+00:00',
            'shipment_ids' => ['ship-a', 'ship-b'],
        ]);
});

it('expone nombre y carga del desvío sostenido de ruta', function (): void {
    $event = new VehicleRouteDeviated('alert-1', 'veh-1', -16.51, -68.16, 240.5, 90, '2026-11-10T17:05:00+00:00');

    expect($event->eventName())->toBe('telemetry.vehicle_route_deviated')
        ->and($event->payload())->toBe([
            'alert_id' => 'alert-1',
            'vehicle_id' => 'veh-1',
            'lat' => -16.51,
            'lng' => -68.16,
            'distance_m' => 240.5,
            'sustained_seconds' => 90,
            'occurred_at' => '2026-11-10T17:05:00+00:00',
        ]);
});

it('expone nombre y carga del exceso de velocidad sostenido', function (): void {
    $event = new VehicleSpeedingSustained('alert-2', 'veh-1', -16.52, -68.17, 95.0, 60.0, 120, '2026-11-10T17:10:00+00:00');

    expect($event->eventName())->toBe('telemetry.vehicle_speeding_sustained')
        ->and($event->payload())->toBe([
            'alert_id' => 'alert-2',
            'vehicle_id' => 'veh-1',
            'lat' => -16.52,
            'lng' => -68.17,
            'speed_kph' => 95.0,
            'limit_kph' => 60.0,
            'sustained_seconds' => 120,
            'occurred_at' => '2026-11-10T17:10:00+00:00',
        ]);
});

it('expone nombre y carga del inicio de desvío', function (): void {
    $event = new VehicleDeviationStarted('alert-3', 'veh-1', '2026-11-10T17:04:00+00:00');

    expect($event->eventName())->toBe('telemetry.vehicle_deviation_started')
        ->and($event->payload())->toBe([
            'vehicle_id' => 'veh-1',
            'since' => '2026-11-10T17:04:00+00:00',
        ]);
});

// --- StreetSegmentId ---

it('da identidad tipada al segmento de calle', function (): void {
    $id = StreetSegmentId::fromString('01920000-0000-7000-8000-000000000001');

    expect($id->toString())->toBe('01920000-0000-7000-8000-000000000001')
        ->and((string) $id)->toBe('01920000-0000-7000-8000-000000000001')
        ->and($id->equals(StreetSegmentId::fromString('01920000-0000-7000-8000-000000000001')))->toBeTrue()
        ->and(StreetSegmentId::generate()->equals(StreetSegmentId::generate()))->toBeFalse();
});

// --- FlushReport ---

it('describe una pasada vacía del buffer de ingesta', function (): void {
    $report = new FlushReport;

    expect($report->isEmpty())->toBeTrue()
        ->and($report->stalled())->toBeFalse();
});

it('marca la pasada entera como estancada cuando todos los grupos fallan', function (): void {
    $report = new FlushReport(batches: 4, groups: 3, pings: 0, failedGroups: 3, errors: ['db down']);

    expect($report->isEmpty())->toBeFalse()
        ->and($report->stalled())->toBeTrue()
        ->and($report->errors)->toBe(['db down']);
});

it('no está estancada cuando solo fallan algunos grupos', function (): void {
    $report = new FlushReport(batches: 4, groups: 3, pings: 10, failedGroups: 1);

    expect($report->stalled())->toBeFalse();
});

// --- IngestReceipt ---

it('describe los tres caminos del acuse de ingesta', function (): void {
    $sync = IngestReceipt::stored();
    expect($sync->accepted)->toBeTrue()
        ->and($sync->mode)->toBe(IngestReceipt::MODE_SYNC)
        ->and($sync->isBuffered())->toBeFalse();

    $buffered = IngestReceipt::buffered();
    expect($buffered->accepted)->toBeTrue()
        ->and($buffered->isBuffered())->toBeTrue();

    $rejected = IngestReceipt::rejected(0);
    expect($rejected->accepted)->toBeFalse()
        ->and($rejected->retryAfterSeconds)->toBe(1)
        ->and($rejected->isBuffered())->toBeFalse();
});

// --- ShipmentBreadcrumbsView ---

it('aplana las migas de pan de un envío a primitivos', function (): void {
    $points = [
        ['lat' => -16.5, 'lng' => -68.15, 'speed_kph' => 30.0, 'heading' => 90, 'recorded_at' => '2026-11-10T17:00:00+00:00'],
        ['lat' => -16.51, 'lng' => -68.16, 'speed_kph' => 28.0, 'heading' => 95, 'recorded_at' => '2026-11-10T17:02:00+00:00'],
    ];
    $view = new ShipmentBreadcrumbsView('ship-1', 'veh-1', 'ABC-123', 'IN_TRANSIT', '2026-11-10T16:55:00+00:00', null, true, 5, $points);

    expect($view->toArray())->toBe([
        'shipment_id' => 'ship-1',
        'vehicle_id' => 'veh-1',
        'plate' => 'ABC-123',
        'delivery_status' => 'IN_TRANSIT',
        'window' => ['from' => '2026-11-10T16:55:00+00:00', 'to' => null, 'open' => true],
        'points_total' => 5,
        'points_returned' => 2,
        'points' => $points,
    ]);
});

// --- VehicleEtaView ---

it('aplana la ETA del vehículo y filtra por envío', function (): void {
    $position = ['lat' => -16.5, 'lng' => -68.15, 'recorded_at' => '2026-11-10T17:00:00+00:00'];
    $stops = [
        ['shipment_id' => 'ship-1', 'sequence' => 1, 'order_reference' => 'PED-1', 'customer_name' => 'Ana', 'lat' => -16.52, 'lng' => -68.16, 'planned_eta' => null, 'eta' => '2026-11-10T17:30:00+00:00', 'remaining_distance_m' => 1200, 'remaining_duration_s' => 300, 'method' => 'osrm', 'computed_at' => '2026-11-10T17:00:00+00:00'],
        ['shipment_id' => 'ship-2', 'sequence' => 2, 'order_reference' => 'PED-2', 'customer_name' => 'Beto', 'lat' => -16.53, 'lng' => -68.17, 'planned_eta' => null, 'eta' => '2026-11-10T17:50:00+00:00', 'remaining_distance_m' => 2400, 'remaining_duration_s' => 600, 'method' => 'osrm', 'computed_at' => '2026-11-10T17:00:00+00:00'],
    ];
    $view = new VehicleEtaView('veh-1', 'ABC-123', $position, false, '2026-11-10T17:00:00+00:00', $stops, true, '2026-11-10T16:58:00+00:00', [['lat' => -16.5, 'lng' => -68.15]]);

    $array = $view->toArray();
    expect($array['vehicle_id'])->toBe('veh-1')
        ->and($array['traffic_aware'])->toBeFalse()
        ->and($array['off_route'])->toBeTrue()
        ->and($array['off_route_since'])->toBe('2026-11-10T16:58:00+00:00')
        ->and($array['reroute_geometry'])->toBe([['lat' => -16.5, 'lng' => -68.15]])
        ->and($array['stops'])->toHaveCount(2);

    $onlyOne = $view->onlyShipment('ship-2');
    expect($onlyOne->stops)->toHaveCount(1)
        ->and($onlyOne->stops[0]['shipment_id'])->toBe('ship-2')
        ->and($onlyOne->offRoute)->toBeTrue();
});
