<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Logistics\Execution\Presentation\Http\ServeEvidenceFileController;
use Logistics\Execution\Presentation\Support\EvidenceFileUrl;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Cobertura de los endpoints de cierre tercerizado (handoff a transportadora), resolución de una entrega
 * fallida, hubs de transferencia y servido de archivos de evidencia. Se omite el middleware de puerta para
 * ejercitar solo los controllers y su cadena CQRS. No caza bugs: recorre los caminos reales.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Cuerpo común de un escaneo (GPS, actor, hora, idempotencia).
 *
 * @return array<string, mixed>
 */
function handoffScanBody(string $shipmentId): array
{
    return [
        'shipment_id' => $shipmentId,
        'unit_id' => 'U-1',
        'lat' => -16.5,
        'lng' => -68.15,
        'device_id' => 'device-01',
        'user_id' => 'user-07',
        'occurred_at' => '2026-10-13T09:00:00+00:00',
        'idempotency_key' => Uuid::generate()->value,
    ];
}

/**
 * Abre una entrega (preparación + carga) para los envíos que requieren una entrega en curso.
 */
function handoffOpenDelivery(string $shipmentId): void
{
    $vehicle = Uuid::generate()->value;
    test()->postJson('/api/v1/app/deliveries/scans/preparation', handoffScanBody($shipmentId) + [
        'vehicle_id' => $vehicle,
    ])->assertOk();
    test()->postJson('/api/v1/app/deliveries/scans/load', handoffScanBody($shipmentId))->assertOk();
}

it('registra la entrega a la transportadora (handoff) de un envio en curso', function (): void {
    $shipment = Uuid::generate()->value;
    handoffOpenDelivery($shipment);

    $this->postJson("/api/v1/app/deliveries/{$shipment}/carrier-handoff", [
        'carrier_hub_node_id' => Uuid::generate()->value,
        'carrier_id' => Uuid::generate()->value,
        'lat' => -16.5,
        'lng' => -68.15,
        // El actor (dispositivo + usuario) sale del token; sin middleware de puerta se toma del cuerpo como
        // respaldo (ver ExecutionController::deviceId/userId). Sin él, DeviceContext::of() lanza 422.
        'device_id' => 'device-01',
        'user_id' => 'user-07',
        'occurred_at' => '2026-10-13T11:00:00+00:00',
        'idempotency_key' => Uuid::generate()->value,
    ])->assertOk();
});

it('rechaza el handoff sin el almacen de la transportadora', function (): void {
    $shipment = Uuid::generate()->value;
    handoffOpenDelivery($shipment);

    $this->postJson("/api/v1/app/deliveries/{$shipment}/carrier-handoff", [
        'idempotency_key' => Uuid::generate()->value,
    ])->assertStatus(422);
});

it('responde 404 al pedir hubs de transferencia de un envio inexistente', function (): void {
    $this->getJson('/api/v1/app/deliveries/'.Uuid::generate()->value.'/carrier-hubs')
        ->assertStatus(404)
        ->assertJsonPath('code', 'shipment_not_found');
});

it('resuelve una entrega fallida reintentando hoy', function (): void {
    $shipment = Uuid::generate()->value;
    handoffOpenDelivery($shipment);
    $this->postJson('/api/v1/app/deliveries/failed', handoffScanBody($shipment) + [
        'reason' => 'CUSTOMER_ABSENT',
    ])->assertOk()->assertJsonPath('data.status', 'FAILED');

    $this->postJson("/api/v1/app/deliveries/{$shipment}/resolve-failure", [
        'resolution' => 'RETRY_TODAY',
    ])->assertOk();
});

it('resuelve una entrega fallida reprogramandola a una fecha', function (): void {
    $shipment = Uuid::generate()->value;
    handoffOpenDelivery($shipment);
    $this->postJson('/api/v1/app/deliveries/failed', handoffScanBody($shipment) + [
        'reason' => 'CUSTOMER_ABSENT',
    ])->assertOk();

    $this->postJson("/api/v1/app/deliveries/{$shipment}/resolve-failure", [
        'resolution' => 'rescheduled',
        'target_date' => '2026-10-20',
    ])->assertOk();
});

it('rechaza una resolucion de fallo invalida', function (): void {
    $shipment = Uuid::generate()->value;

    $this->postJson("/api/v1/app/deliveries/{$shipment}/resolve-failure", [
        'resolution' => 'NOPE',
    ])->assertStatus(422);
});

// ── ServeEvidenceFileController (servido directo del archivo) ────────────────────

it('sirve un archivo de evidencia existente de un disco valido', function (): void {
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/firma-1.png', 'png-bytes');

    $controller = new ServeEvidenceFileController;
    $response = $controller('pod', EvidenceFileUrl::encode('evidence/firma-1.png'));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('responde 404 cuando el disco de evidencia no es valido', function (): void {
    $controller = new ServeEvidenceFileController;
    $controller('disco-arbitrario', EvidenceFileUrl::encode('evidence/x.png'));
})->throws(NotFoundHttpException::class);

it('responde 404 cuando el archivo de evidencia no existe', function (): void {
    Storage::fake('pod');

    $controller = new ServeEvidenceFileController;
    $controller('pod', EvidenceFileUrl::encode('evidence/ausente.png'));
})->throws(NotFoundHttpException::class);

it('responde 404 cuando el path de evidencia no es decodificable', function (): void {
    $controller = new ServeEvidenceFileController;
    $controller('pod', '..');
})->throws(NotFoundHttpException::class);
