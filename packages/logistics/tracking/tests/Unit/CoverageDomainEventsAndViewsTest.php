<?php

declare(strict_types=1);

use Logistics\Tracking\Application\ReadModel\CustomerContact;
use Logistics\Tracking\Application\ReadModel\ShipmentTrackingView;
use Logistics\Tracking\Application\ReadModel\UnitTrackingView;
use Logistics\Tracking\Domain\Event\SatisfactionSurveyRecorded;
use Logistics\Tracking\Domain\Event\ShipmentTrackingCorrected;
use Logistics\Tracking\Domain\ValueObject\SurveyReason;

/**
 * Cobertura de eventos de dominio, el enum SurveyReason y los modelos de lectura internos del contexto
 * tracking que la suite no ejercitaba. PHP puro (sin base de datos): nombre/carga de los eventos, los
 * casos del enum y el toArray() de las vistas.
 */

// --- SatisfactionSurveyRecorded ---

it('expone nombre y carga de la encuesta de satisfacción registrada', function (): void {
    $event = new SatisfactionSurveyRecorded('survey-1', 'ship-1', 4, 'Todo bien', 'LATE');

    expect($event->eventName())->toBe('tracking.satisfaction_survey_recorded')
        ->and($event->aggregateId())->toBe('survey-1')
        ->and($event->payload())->toBe([
            'shipment_id' => 'ship-1',
            'rating' => 4,
            'comment' => 'Todo bien',
            'reason' => 'LATE',
        ]);
});

it('permite comentario y motivo nulos en la encuesta', function (): void {
    $event = new SatisfactionSurveyRecorded('survey-2', 'ship-2', 5, null, null);

    expect($event->payload()['comment'])->toBeNull()
        ->and($event->payload()['reason'])->toBeNull();
});

// --- ShipmentTrackingCorrected ---

it('expone nombre y carga de la corrección manual del seguimiento', function (): void {
    $event = new ShipmentTrackingCorrected(
        'track-1',
        'ship-9',
        'IN_TRANSIT',
        'DELIVERED',
        'Entrega confirmada por el cliente',
        'user-1',
        'Operador Uno',
        '2026-11-10T20:30:00+00:00',
        true,
        'PED-123',
    );

    expect($event->eventName())->toBe('tracking.shipment_corrected')
        ->and($event->aggregateId())->toBe('track-1')
        ->and($event->payload())->toBe([
            'tracking_id' => 'track-1',
            'shipment_id' => 'ship-9',
            'order_reference' => 'PED-123',
            'from' => 'IN_TRANSIT',
            'to' => 'DELIVERED',
            'reason' => 'Entrega confirmada por el cliente',
            'actor_id' => 'user-1',
            'actor_name' => 'Operador Uno',
            'at' => '2026-11-10T20:30:00+00:00',
            'notify_customer' => true,
        ]);
});

it('deja la referencia de pedido nula por defecto en la corrección', function (): void {
    $event = new ShipmentTrackingCorrected(
        'track-2',
        null,
        'PENDING',
        'IN_TRANSIT',
        'Ajuste',
        'user-2',
        'Operador Dos',
        '2026-11-11T09:00:00+00:00',
        false,
    );

    expect($event->payload()['order_reference'])->toBeNull()
        ->and($event->payload()['shipment_id'])->toBeNull()
        ->and($event->payload()['notify_customer'])->toBeFalse();
});

// --- SurveyReason ---

it('cubre todos los casos del enum de motivos de insatisfacción', function (): void {
    expect(SurveyReason::cases())->toHaveCount(5)
        ->and(SurveyReason::Late->value)->toBe('LATE')
        ->and(SurveyReason::Damaged->value)->toBe('DAMAGED')
        ->and(SurveyReason::Incomplete->value)->toBe('INCOMPLETE')
        ->and(SurveyReason::Courier->value)->toBe('COURIER')
        ->and(SurveyReason::Other->value)->toBe('OTHER')
        ->and(SurveyReason::from('LATE'))->toBe(SurveyReason::Late)
        ->and(SurveyReason::tryFrom('NOPE'))->toBeNull();
});

// --- CustomerContact ---

it('guarda el contacto del cliente con email y teléfono', function (): void {
    $contact = new CustomerContact('cliente@dismac.test', '70000000');

    expect($contact->email)->toBe('cliente@dismac.test')
        ->and($contact->phone)->toBe('70000000');

    $sinDatos = new CustomerContact(null, null);
    expect($sinDatos->email)->toBeNull()->and($sinDatos->phone)->toBeNull();
});

// --- ShipmentTrackingView ---

it('aplana el seguimiento interno de un envío a primitivos', function (): void {
    $view = new ShipmentTrackingView(
        id: 'track-1',
        shipmentId: 'ship-1',
        token: 'tok-abc',
        status: 'IN_TRANSIT',
        remainingStops: 2,
        routePosition: 3,
        eta: '2026-11-10T18:00:00+00:00',
        lastPosition: ['lat' => -16.5, 'lng' => -68.15, 'reported_at' => '2026-11-10T17:00:00+00:00'],
        shipmentExternalId: 'PED-123',
        positionIsLive: true,
        atStoreAt: null,
        readyForPickup: false,
    );

    expect($view->toArray())->toBe([
        'id' => 'track-1',
        'shipment_id' => 'ship-1',
        'shipment_external_id' => 'PED-123',
        'token' => 'tok-abc',
        'status' => 'IN_TRANSIT',
        'remaining_stops' => 2,
        'route_position' => 3,
        'eta' => '2026-11-10T18:00:00+00:00',
        'last_position' => ['lat' => -16.5, 'lng' => -68.15, 'reported_at' => '2026-11-10T17:00:00+00:00'],
        'position_is_live' => true,
        'at_store_at' => null,
        'ready_for_pickup' => false,
    ]);
});

// --- UnitTrackingView ---

it('aplana el seguimiento interno de una unidad con producto legible', function (): void {
    $view = new UnitTrackingView(
        id: 'ut-1',
        unitId: 'unit-1',
        shipmentId: 'ship-1',
        status: 'LOADED',
        lastLocationId: 'loc-1',
        lastSeenAt: '2026-11-10T17:00:00+00:00',
        label: 'Unidad 1 de 2',
        sku: 'SKU-100',
        productName: 'Heladera Dismac',
        productImageUrl: 'https://cdn.dismac.test/sku-100.jpg',
        pieceIndex: 1,
        pieceTotal: 2,
        labelId: '01JABCDEF',
        location: 'A-03-2',
    );

    $array = $view->toArray();

    expect($array['id'])->toBe('ut-1')
        ->and($array['sku'])->toBe('SKU-100')
        ->and($array['product_name'])->toBe('Heladera Dismac')
        ->and($array['piece_index'])->toBe(1)
        ->and($array['piece_total'])->toBe(2)
        ->and($array['label_id'])->toBe('01JABCDEF')
        ->and($array['location'])->toBe('A-03-2');
});

it('usa los valores por defecto legibles del seguimiento de unidad', function (): void {
    $view = new UnitTrackingView(
        id: 'ut-2',
        unitId: 'unit-2',
        shipmentId: 'ship-2',
        status: 'PENDING',
        lastLocationId: null,
        lastSeenAt: null,
    );

    $array = $view->toArray();

    expect($array['sku'])->toBe('')
        ->and($array['product_name'])->toBe('Producto')
        ->and($array['product_image_url'])->toBeNull()
        ->and($array['label'])->toBeNull()
        ->and($array['location'])->toBeNull();
});
