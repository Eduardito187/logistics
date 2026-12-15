<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Execution\Presentation\Http\Request\ProofOfDeliveryRequest;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Foto del STORE-DROP (entrega en tienda del chofer) que NO salió de la subida. Antes el endpoint aceptaba
 * cualquier `photo_path` (p. ej. el literal "pendiente"); ahora, igual que el POD de mostrador, la referencia
 * —si se manda— debe existir en su disco de evidencia, o venir con `has_photo:true` (sube por la cola
 * offline). La foto del store-drop es OPCIONAL, así que sin foto la entrega en tienda se registra igual.
 */
beforeEach(function (): void {
    // El store-drop no usa el actor (no graba device/user), así que el POD de evidencia se prueba sin auth.
    $this->withoutMiddleware();
    Storage::fake('pod');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Pedido de cliente con retiro en una tienda, ya cargado en un camión. Devuelve [shipmentId, storeId].
 *
 * @return array{0: string, 1: string}
 */
function sdpxPickupOnTruck(): array
{
    $storeId = (string) Str::uuid7();
    DB::table('network_nodes')->insert([
        'id' => $storeId,
        'code' => 'T-'.Str::upper(Str::random(6)),
        'name' => 'Tienda de prueba',
        'type' => 'store',
        'lat' => -17.78,
        'lng' => -63.18,
        'status' => 'active',
    ]);

    $shipment = ShipmentRecord::factory()->create([
        'external_id' => 'PED-SDPX-'.Str::random(6),
        'destination_node_id' => $storeId,
        'source' => 'MAGENTO',
        'status' => 'IN_EXECUTION',
        'customer_email' => 'cliente@dismac.test',
    ]);

    DeliveryRecord::factory()->create([
        'shipment_id' => $shipment->id,
        'vehicle_id' => (string) Str::uuid7(),
        'status' => 'LOADED',
    ]);

    return [(string) $shipment->id, $storeId];
}

it('rechaza con 422 un store-drop con una foto que no se subió ("pendiente")', function (): void {
    [$shipmentId, $storeId] = sdpxPickupOnTruck();

    $this->postJson("/api/v1/app/deliveries/{$shipmentId}/store-drop", [
        'node_id' => $storeId,
        'photo_path' => 'pendiente',
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'photo_not_uploaded')
        ->assertJsonPath('detail', ProofOfDeliveryRequest::PHOTO_NOT_UPLOADED);

    // No cerró la parada: la foto falsa no registró el hecho.
    expect(DeliveryRecord::query()->where('shipment_id', $shipmentId)->firstOrFail()->getAttribute('store_dropped_at'))->toBeNull();
});

it('acepta el store-drop con `has_photo:true` aunque la foto todavía no exista (sube por la cola)', function (): void {
    [$shipmentId, $storeId] = sdpxPickupOnTruck();

    $this->postJson("/api/v1/app/deliveries/{$shipmentId}/store-drop", [
        'node_id' => $storeId,
        'photo_path' => 'pod/'.$shipmentId.'/tienda.jpg',
        'has_photo' => true,
    ])->assertOk();

    expect(DeliveryRecord::query()->where('shipment_id', $shipmentId)->firstOrFail()->getAttribute('store_dropped_at'))->not->toBeNull();
});

it('acepta el store-drop con una foto que SÍ existe en el disco de evidencia', function (): void {
    [$shipmentId, $storeId] = sdpxPickupOnTruck();
    $path = 'pod/'.$shipmentId.'/tienda.jpg';
    Storage::disk('pod')->put($path, 'jpg');

    $this->postJson("/api/v1/app/deliveries/{$shipmentId}/store-drop", [
        'node_id' => $storeId,
        'photo_path' => $path,
    ])->assertOk();

    expect(DeliveryRecord::query()->where('shipment_id', $shipmentId)->firstOrFail()->getAttribute('store_drop_photo_path'))->toBe($path);
});

it('acepta el store-drop SIN foto (la foto es opcional/informativa)', function (): void {
    [$shipmentId, $storeId] = sdpxPickupOnTruck();

    $this->postJson("/api/v1/app/deliveries/{$shipmentId}/store-drop", [
        'node_id' => $storeId,
    ])->assertOk();

    expect(DeliveryRecord::query()->where('shipment_id', $shipmentId)->firstOrFail()->getAttribute('store_dropped_at'))->not->toBeNull();
});
