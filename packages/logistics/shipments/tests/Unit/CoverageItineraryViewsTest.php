<?php

declare(strict_types=1);

use Logistics\Shipments\Application\ReadModel\ShipmentItineraryLegView;
use Logistics\Shipments\Application\ReadModel\ShipmentItineraryView;

/**
 * Cobertura de los ReadModels de exposición del itinerario multi-tramo: su forma primitiva (toArray).
 * Test PURO: arma las vistas a mano y asegura el shape que viaja al JSON del endpoint app y a la ficha admin.
 */
it('serializa un tramo enriquecido con todos sus campos legibles', function (): void {
    $leg = new ShipmentItineraryLegView(
        seq: 1,
        haulageMode: 'own_fleet',
        status: 'in_transit',
        fromNodeName: 'CD La Paz',
        toNodeName: 'Tienda Miraflores',
        fromDepartment: 'La Paz',
        toDepartment: 'La Paz',
        carrierName: null,
        controlPoint: 'in_transit',
        controlPointLabel: 'In transit',
        departedAt: '2026-12-01T10:00:00+00:00',
        arrivedAt: null,
    );

    expect($leg->toArray())->toBe([
        'seq' => 1,
        'haulage_mode' => 'own_fleet',
        'status' => 'in_transit',
        'from_node_name' => 'CD La Paz',
        'to_node_name' => 'Tienda Miraflores',
        'from_department' => 'La Paz',
        'to_department' => 'La Paz',
        'carrier_name' => null,
        'control_point' => 'in_transit',
        'control_point_label' => 'In transit',
        'departed_at' => '2026-12-01T10:00:00+00:00',
        'arrived_at' => null,
    ]);
});

it('serializa el itinerario con su id y sus tramos en orden', function (): void {
    $leg1 = new ShipmentItineraryLegView(1, 'own_fleet', 'closed', 'CD', 'Agencia', 'La Paz', 'Santa Cruz', null, 'arrived', 'Arrived', null, '2026-12-02T09:00:00+00:00');
    $leg2 = new ShipmentItineraryLegView(2, 'third_party', 'pending', 'Agencia', null, 'Santa Cruz', 'Santa Cruz', 'Transportes XYZ', 'not_started', 'Not started', null, null);

    $view = new ShipmentItineraryView('01920000-0000-7000-8000-000000000001', [$leg1, $leg2]);
    $array = $view->toArray();

    expect($array['shipment_id'])->toBe('01920000-0000-7000-8000-000000000001')
        ->and($array['legs'])->toHaveCount(2)
        ->and($array['legs'][0]['seq'])->toBe(1)
        ->and($array['legs'][1]['carrier_name'])->toBe('Transportes XYZ');
});

it('serializa un itinerario sin tramos como lista vacía', function (): void {
    $view = new ShipmentItineraryView('01920000-0000-7000-8000-000000000002', []);

    expect($view->toArray())->toBe([
        'shipment_id' => '01920000-0000-7000-8000-000000000002',
        'legs' => [],
    ]);
});
