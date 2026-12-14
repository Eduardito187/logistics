<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;
use Logistics\Tracking\Infrastructure\Persistence\Eloquent\TrackingRecord;

/**
 * Alcance de las LECTURAS por id de envío y de la ESCRITURA de GPS de la app:
 *  - GET  /app/tracking/shipments/{shipmentId}         (ShipmentTrackingController@show)
 *  - GET  /app/tracking/shipments/{shipmentId}/units   (ShipmentUnitsController@index)
 *  - POST /app/tracking/shipments/{shipmentId}/position (TruckPositionController@store) — evita el spoofing
 *    de GPS de envíos de otras tripulaciones;
 *  - GET  /app/deliveries/{shipmentId}                 (GetDeliveryStateController).
 *
 * Todas llevan `{shipmentId}` → el alcance lo aplica el middleware `order.scope`. Un usuario de terreno de
 * OTRA ciudad recibe 403 `out_of_scope_city`; la oficina y la ciudad del envío pasan.
 *
 * REQUISITO: este test valida el middleware `order.scope` en esas rutas (routes/api/tracking.php y
 * routes/api/execution.php). Con los snippets de middleware aplicados pasa; sin ellos, las lecturas no se
 * acotan. Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    // Se dejan ACTIVOS `order.scope` (lo que se prueba); se omiten solo el token de dispositivo y la idempotencia.
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Usuario de la app con ese rol y esos vínculos (city…), ya autenticado.
 *
 * @param array<string, mixed> $links
 */
function trsActingAs(Role $role, array $links = []): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($links !== []) {
        $user->forceFill($links)->save();
    }
    test()->actingAs($user, 'sanctum');

    return $user;
}

/** Nodo de red de ese tipo y departamento; devuelve su id. */
function trsNode(string $type, string $department): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => 'TRS-'.Str::upper(Str::random(8)),
        'name' => $type.' '.$department,
        'type' => $type,
        'department' => $department,
        'lat' => -17.0,
        'lng' => -65.0,
        'status' => 'active',
    ]);

    return $id;
}

/** Envío de santa_cruz con seguimiento en curso y una entrega; devuelve su id. */
function trsSantaCruzShipment(): string
{
    $origin = trsNode('distribution_center', 'santa_cruz');
    $destination = trsNode('store', 'santa_cruz');

    $shipment = ShipmentRecord::factory()->forNode($destination)->create([
        'origin_node_id' => $origin,
        'status' => 'PLANNED',
    ]);

    TrackingRecord::factory()->onTheWay()->create([
        'shipment_id' => $shipment->id,
        'last_lat' => null,
        'last_lng' => null,
        'last_position_at' => null,
    ]);

    DB::table('execution_deliveries')->insert([
        'id' => (string) Str::uuid7(),
        'shipment_id' => $shipment->id,
        'vehicle_id' => (string) Str::uuid7(),
        'status' => 'LOADED',
    ]);

    return $shipment->id;
}

/**
 * @return array<int, array{0: string, 1: string}>
 */
function trsReadEndpoints(string $shipmentId): array
{
    return [
        ['GET', '/api/v1/app/tracking/shipments/'.$shipmentId],
        ['GET', '/api/v1/app/tracking/shipments/'.$shipmentId.'/units'],
        ['GET', '/api/v1/app/deliveries/'.$shipmentId],
    ];
}

/**
 * @return array<string, mixed>
 */
function trsPosition(): array
{
    return ['lat' => -17.78, 'lng' => -63.18, 'reported_at' => '2026-12-01T12:00:00+00:00'];
}

it('el planificador de otra ciudad no lee ni escribe GPS del envío (403 out_of_scope_city)', function (): void {
    $shipmentId = trsSantaCruzShipment();

    trsActingAs(Role::Planificador, ['city' => 'la_paz']);

    foreach (trsReadEndpoints($shipmentId) as [$method, $uri]) {
        test()->json($method, $uri)
            ->assertStatus(403)
            ->assertJsonPath('code', 'out_of_scope_city')
            ->assertJsonPath('error.code', 'out_of_scope_city');
    }

    // La escritura de posición (spoofing de GPS de otra tripulación) también se corta.
    test()->postJson('/api/v1/app/tracking/shipments/'.$shipmentId.'/position', trsPosition())
        ->assertStatus(403)
        ->assertJsonPath('code', 'out_of_scope_city');
});

it('el planificador de la ciudad del envío lee y escribe la posición', function (): void {
    $shipmentId = trsSantaCruzShipment();

    trsActingAs(Role::Planificador, ['city' => 'santa_cruz']);

    foreach (trsReadEndpoints($shipmentId) as [$method, $uri]) {
        test()->json($method, $uri)->assertOk();
    }

    test()->postJson('/api/v1/app/tracking/shipments/'.$shipmentId.'/position', trsPosition())
        ->assertStatus(202)
        ->assertJsonPath('data.accepted', true);
});

it('la oficina (admin) lee y escribe cualquier envío', function (): void {
    $shipmentId = trsSantaCruzShipment();

    trsActingAs(Role::Admin);

    foreach (trsReadEndpoints($shipmentId) as [$method, $uri]) {
        test()->json($method, $uri)->assertOk();
    }

    test()->postJson('/api/v1/app/tracking/shipments/'.$shipmentId.'/position', trsPosition())
        ->assertStatus(202);
});
