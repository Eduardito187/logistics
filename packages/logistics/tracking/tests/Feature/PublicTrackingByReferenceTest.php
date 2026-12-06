<?php

declare(strict_types=1);

use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;
use Logistics\Tracking\Domain\ValueObject\TrackingToken;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;
use Logistics\Tracking\Infrastructure\Persistence\Eloquent\TrackingRecord;

/** Mensaje al cliente para 2 paradas restantes (prefijo único del archivo para no chocar en el scope global). */
const PUBTRACK_REF_STOPS_MSG = 'Tu pedido está a 2 paradas.';

/**
 * Seguimiento público por REFERENCIA de pedido: el endpoint JSON de canal (by-order), el iframe embebible
 * y su endpoint de estado. Resuelve id externo del pedido, UUID del pedido (vía `shipments`) y UUID del
 * envío; 404 genérico cuando no resuelve; sin PII; framing permitido en la página.
 *
 * Se omite el middleware de puerta (auth/canal/throttle) para ejercitar solo el contrato. Corre contra
 * logistics_test (RefreshDatabase).
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Crea un seguimiento "en camino" con referencia y envío controlados. */
function byRefTracking(string $orderReference, ?string $shipmentId = null): TrackingRecord
{
    return TrackingRecord::factory()->create([
        'shipment_id' => $shipmentId ?? Uuid::generate()->value,
        'order_reference' => $orderReference,
        'token' => TrackingToken::generate()->toString(),
        'status' => VisibleStatus::OnTheWay->value,
        'route_position' => 3,
        'remaining_stops' => 2,
        'eta' => null,
        'last_lat' => null,
        'last_lng' => null,
        'last_position_at' => null,
    ]);
}

it('resuelve el seguimiento por el id externo del pedido (order_reference)', function (): void {
    byRefTracking('70012345');

    $this->getJson('/api/v1/channels/tracking/by-order/70012345')
        ->assertOk()
        ->assertJsonPath('data.status', VisibleStatus::OnTheWay->value)
        ->assertJsonPath('data.remaining_stops', 2)
        ->assertJsonPath('data.stops_message', PUBTRACK_REF_STOPS_MSG);
});

it('resuelve el seguimiento por el UUID del envío', function (): void {
    $shipmentId = Uuid::generate()->value;
    byRefTracking('70012346', $shipmentId);

    $this->getJson("/api/v1/channels/tracking/by-order/{$shipmentId}")
        ->assertOk()
        ->assertJsonPath('data.status', VisibleStatus::OnTheWay->value);
});

it('resuelve el seguimiento por el UUID del pedido vía shipments.external_id', function (): void {
    $orderUuid = Uuid::generate()->value;
    $shipment = ShipmentRecord::factory()->create(['external_id' => $orderUuid]);
    // Sin order_reference en el seguimiento: fuerza el camino frío por el JOIN con shipments.
    byRefTracking('', $shipment->id);
    TrackingRecord::query()->where('shipment_id', $shipment->id)->update(['order_reference' => null]);

    $this->getJson("/api/v1/channels/tracking/by-order/{$orderUuid}")
        ->assertOk()
        ->assertJsonPath('data.status', VisibleStatus::OnTheWay->value);
});

it('devuelve 404 genérico cuando la referencia no corresponde a ningún seguimiento', function (): void {
    $this->getJson('/api/v1/channels/tracking/by-order/99999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'tracking_not_found');
});

it('no expone PII ni claves internas en el payload por referencia', function (): void {
    $shipmentId = Uuid::generate()->value;
    $tracking = byRefTracking('70012347', $shipmentId);

    $response = $this->getJson('/api/v1/channels/tracking/by-order/70012347')->assertOk();
    $flat = (string) json_encode($response->json('data'));

    // Ni id de envío, ni id de seguimiento, ni token, ni la referencia del pedido viajan en el payload.
    expect($flat)->not->toContain($shipmentId)
        ->and($flat)->not->toContain($tracking->id)
        ->and($flat)->not->toContain($tracking->token)
        ->and($flat)->not->toContain('70012347');
});

it('emite ETag y cache-control público en la ruta por referencia', function (): void {
    byRefTracking('70012348');

    $response = $this->getJson('/api/v1/channels/tracking/by-order/70012348')->assertOk();

    expect((string) $response->headers->get('Cache-Control'))->toContain('public')
        ->and($response->headers->has('ETag'))->toBeTrue();
});

it('renderiza la página embebible con el estado y el mensaje, y permite el framing', function (): void {
    byRefTracking('70012349');

    $response = $this->get('/track/embed/70012349')
        ->assertOk()
        ->assertSee(PUBTRACK_REF_STOPS_MSG);

    // Framing permitido desde cualquier origen y sin X-Frame-Options (embed público sin PII).
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain('frame-ancestors *')
        ->and($response->headers->has('X-Frame-Options'))->toBeFalse();
});

it('renderiza 404 genérico en la página embebible para una referencia inexistente', function (): void {
    $this->get('/track/embed/99999999')
        ->assertNotFound()
        ->assertSee('no está disponible', false);
});

it('responde el estado JSON público que pollea el iframe', function (): void {
    byRefTracking('70012350');

    $this->getJson('/track/embed/70012350/state')
        ->assertOk()
        ->assertJsonPath('data.status', VisibleStatus::OnTheWay->value)
        ->assertJsonPath('data.stops_message', PUBTRACK_REF_STOPS_MSG);
});

it('devuelve 404 genérico en el estado JSON del iframe para una referencia inexistente', function (): void {
    $this->getJson('/track/embed/99999999/state')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'tracking_not_found');
});
