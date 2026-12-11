<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseCycleCountRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

// Código de barras de prueba reutilizado en los escenarios de resolución, put-away y picking.
const WH_FIELD_API_BARCODE = '7501234567890';
// Ruta de put-away de la API de campo (ejercida por varios escenarios).
const WH_FIELD_API_PUT_AWAY = '/api/v1/app/warehouse/put-away';

/*
| API de campo del WMS para la app (Ola 0 P0): put-away, resolución de código de barras, conteo cíclico,
| picking y layout. Se prueban el camino feliz (200), la validación (422), el actor desde el token (NO del
| cuerpo) y el alcance por ciudad/nodo (403). Corre contra logistics_test.
*/

/**
 * Token de un usuario de la app ligado a un dispositivo vigente (la puerta app lo exige). `city` fija la
 * ciudad del usuario para probar el alcance; null = sin ciudad (fail-open).
 *
 * @return array{0: string, 1: User}
 */
function warehouseAppBearer(?string $city = null): array
{
    $user = User::factory()->create($city !== null ? ['city' => $city] : []);
    $device = Device::create([
        'user_id' => $user->getKey(),
        'fingerprint' => 'fp-wh-'.uniqid(),
        'platform' => 'android',
    ]);

    $issued = $user->createToken('scanner');
    /** @var PersonalAccessToken $token */
    $token = $issued->accessToken;
    $token->forceFill(['device_id' => $device->getKey()])->save();

    return [$issued->plainTextToken, $user];
}

it('resuelve un código de barras a su producto (SKU + etiqueta)', function (): void {
    [$token] = warehouseAppBearer();
    WarehouseProductBarcodeRecord::factory()->mapping(WH_FIELD_API_BARCODE, 'SKU-ABC')->create();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/resolve-barcode?code=7501234567890')
        ->assertOk()
        ->assertJsonPath('data.sku', 'SKU-ABC')
        ->assertJsonPath('data.product_label', 'SKU-ABC');
});

it('responde 404 cuando el código de barras no está mapeado', function (): void {
    [$token] = warehouseAppBearer();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/resolve-barcode?code=0000000000000')
        ->assertStatus(404)
        ->assertJsonPath('code', 'barcode_not_found')
        ->assertJsonPath('error.code', 'barcode_not_found');
});

it('exige el código de barras en la resolución (422)', function (): void {
    [$token] = warehouseAppBearer();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/resolve-barcode')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});

it('ubica (put-away) stock escaneado y suma la cantidad en la ubicación', function (): void {
    [$token] = warehouseAppBearer();
    $location = WarehouseLocationRecord::factory()->create();
    WarehouseProductBarcodeRecord::factory()->mapping(WH_FIELD_API_BARCODE, 'SKU-ABC')->create();

    $this->withToken($token)
        ->postJson(WH_FIELD_API_PUT_AWAY, [
            'barcode' => WH_FIELD_API_BARCODE,
            'node_id' => $location->node_id,
            'location_id' => $location->getKey(),
            'quantity' => 7,
        ])
        ->assertOk()
        ->assertJsonPath('data.sku', 'SKU-ABC')
        ->assertJsonPath('data.quantity', 7);

    $inventory = WarehouseLocationInventoryRecord::query()
        ->where('location_id', $location->getKey())
        ->where('sku', 'SKU-ABC')
        ->first();

    expect($inventory)->not->toBeNull()
        ->and($inventory?->quantity)->toBe(7);
});

it('rechaza un put-away con cantidad inválida (422)', function (): void {
    [$token] = warehouseAppBearer();
    $location = WarehouseLocationRecord::factory()->create();

    $this->withToken($token)
        ->postJson(WH_FIELD_API_PUT_AWAY, [
            'barcode' => WH_FIELD_API_BARCODE,
            'node_id' => $location->node_id,
            'location_id' => $location->getKey(),
            'quantity' => 0,
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});

it('toma el actor del conteo cíclico del TOKEN, no del cuerpo', function (): void {
    [$token, $user] = warehouseAppBearer();
    $location = WarehouseLocationRecord::factory()->create();

    $this->withToken($token)
        ->postJson('/api/v1/app/warehouse/cycle-count', [
            'location_id' => $location->getKey(),
            'sku' => 'SKU-XYZ',
            'counted_quantity' => 5,
            // El cuerpo intenta suplantar el actor: debe IGNORARSE (el actor sale del token).
            'counted_by' => 'intruso',
        ])
        ->assertOk()
        ->assertJsonPath('data.counted_by', (string) $user->getKey());

    $count = WarehouseCycleCountRecord::query()
        ->where('location_id', $location->getKey())
        ->where('sku', 'SKU-XYZ')
        ->first();

    expect($count)->not->toBeNull()
        ->and($count?->counted_by)->toBe((string) $user->getKey())
        ->and($count?->counted_by)->not->toBe('intruso');
});

it('reserva, confirma y libera un pick sobre stock ubicado', function (): void {
    [$token] = warehouseAppBearer();
    $location = WarehouseLocationRecord::factory()->create();
    WarehouseProductBarcodeRecord::factory()->mapping(WH_FIELD_API_BARCODE, 'SKU-ABC')->create();

    // Primero ubicar 10 unidades para tener saldo disponible.
    $this->withToken($token)->postJson(WH_FIELD_API_PUT_AWAY, [
        'barcode' => WH_FIELD_API_BARCODE,
        'node_id' => $location->node_id,
        'location_id' => $location->getKey(),
        'quantity' => 10,
    ])->assertOk();

    $this->withToken($token)->postJson('/api/v1/app/warehouse/picks', [
        'location_id' => $location->getKey(),
        'sku' => 'SKU-ABC',
        'quantity' => 4,
    ])->assertOk()->assertJsonPath('data.action', 'reserved');

    $this->withToken($token)->postJson('/api/v1/app/warehouse/picks/confirm', [
        'location_id' => $location->getKey(),
        'sku' => 'SKU-ABC',
        'quantity' => 4,
    ])->assertOk()->assertJsonPath('data.action', 'confirmed');

    $inventory = WarehouseLocationInventoryRecord::query()
        ->where('location_id', $location->getKey())
        ->where('sku', 'SKU-ABC')
        ->first();

    // Confirmar el pick sacó 4 del estante: quedan 6.
    expect($inventory?->quantity)->toBe(6);

    // Reservar 2 y liberarlas vuelve a dejarlas disponibles (sin tocar la cantidad vigente).
    $this->withToken($token)->postJson('/api/v1/app/warehouse/picks', [
        'location_id' => $location->getKey(),
        'sku' => 'SKU-ABC',
        'quantity' => 2,
    ])->assertOk();

    $this->withToken($token)->postJson('/api/v1/app/warehouse/picks/release', [
        'location_id' => $location->getKey(),
        'sku' => 'SKU-ABC',
        'quantity' => 2,
    ])->assertOk()->assertJsonPath('data.action', 'released');

    expect($inventory->fresh()?->quantity)->toBe(6)
        ->and($inventory->fresh()?->reserved)->toBe(0);
});

it('niega la operación en un nodo fuera del alcance del usuario (403)', function (): void {
    // Usuario de La Paz intentando ubicar en un nodo de Santa Cruz.
    [$token] = warehouseAppBearer(Department::LaPaz->value);
    $node = NodeRecord::factory()->inDepartment(Department::SantaCruz)->create();
    $location = WarehouseLocationRecord::factory()->forNode($node->getKey())->create();
    WarehouseProductBarcodeRecord::factory()->mapping(WH_FIELD_API_BARCODE, 'SKU-ABC')->create();

    $this->withToken($token)
        ->postJson(WH_FIELD_API_PUT_AWAY, [
            'barcode' => WH_FIELD_API_BARCODE,
            'node_id' => $node->getKey(),
            'location_id' => $location->getKey(),
            'quantity' => 3,
        ])
        ->assertStatus(403)
        ->assertJsonPath('code', 'out_of_scope_city')
        ->assertJsonPath('error.code', 'out_of_scope_city');
});

it('devuelve el layout espacial de un nodo', function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        $this->markTestSkipped('El layout agrega en SQL de PostgreSQL.');
    }

    [$token] = warehouseAppBearer();
    $node = NodeRecord::factory()->inDepartment(Department::LaPaz)->create();
    WarehouseLocationRecord::factory()->forNode($node->getKey())->create([
        'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/layout?node_id='.$node->getKey())
        ->assertOk()
        ->assertJsonPath('data.node_id', $node->getKey())
        ->assertJsonStructure(['data' => ['node_id', 'envelope', 'bins']]);
});
