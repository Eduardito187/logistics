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

/**
 * Alcance de GET /app/deliveries/{shipmentId}/evidence: la evidencia lleva PII del cliente y enlaces
 * firmados, así que solo la ve la oficina (admin/supervisor) o quien tiene el envío en su alcance (ciudad /
 * nodo / asignación). Un usuario de terreno de OTRA ciudad recibe 403 `out_of_scope_city` y NO se le resuelve
 * ninguna URL firmada. Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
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
function gdeActingAs(Role $role, array $links = []): User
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
function gdeNode(string $type, string $department): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => 'GDE-'.Str::upper(Str::random(8)),
        'name' => $type.' '.$department,
        'type' => $type,
        'department' => $department,
        'lat' => -17.0,
        'lng' => -65.0,
        'status' => 'active',
    ]);

    return $id;
}

/** Envío de santa_cruz (CD santa_cruz → tienda santa_cruz) con una evidencia capturada; devuelve su id. */
function gdeSantaCruzShipmentWithEvidence(): string
{
    $origin = gdeNode('distribution_center', 'santa_cruz');
    $destination = gdeNode('store', 'santa_cruz');

    $shipment = ShipmentRecord::factory()->forNode($destination)->create([
        'origin_node_id' => $origin,
        'status' => 'DELIVERED',
    ]);

    DB::table('execution_delivery_evidence')->insert([
        'id' => (string) Str::uuid7(),
        'shipment_id' => $shipment->id,
        'kind' => 'signature',
        'storage_disk' => 'evidence',
        'storage_path' => 'tests/signature-'.Str::random(12).'.jpg',
        'sha256' => hash('sha256', 'firma'.Str::random(8)),
        'captured_at' => now(),
    ]);

    return $shipment->id;
}

it('el planificador de otra ciudad recibe 403 out_of_scope_city y no se filtra la evidencia', function (): void {
    $shipmentId = gdeSantaCruzShipmentWithEvidence();

    // Planificador de La Paz (acotado por ciudad): el envío sale y llega a Santa Cruz → fuera de su alcance.
    gdeActingAs(Role::Planificador, ['city' => 'la_paz']);

    $denied = test()->getJson('/api/v1/app/deliveries/'.$shipmentId.'/evidence')
        ->assertStatus(403)
        ->assertJsonPath('status', 403)
        ->assertJsonPath('code', 'out_of_scope_city')
        ->assertJsonPath('error.code', 'out_of_scope_city');

    // El cuerpo es el problema RFC 7807, no la evidencia: ninguna URL firmada ni dato del cliente se filtra.
    expect($denied->json('detail'))->toBeString()->not->toBe('')
        ->and($denied->json('error.message'))->toBe($denied->json('detail'))
        ->and($denied->json('data'))->toBeNull();
});

it('el planificador de la misma ciudad ve la evidencia del envío', function (): void {
    $shipmentId = gdeSantaCruzShipmentWithEvidence();

    gdeActingAs(Role::Planificador, ['city' => 'santa_cruz']);

    test()->getJson('/api/v1/app/deliveries/'.$shipmentId.'/evidence')
        ->assertOk()
        ->assertJsonStructure(['data' => [['kind', 'url']]]);
});

it('la oficina (admin) ve la evidencia de cualquier envío', function (): void {
    $shipmentId = gdeSantaCruzShipmentWithEvidence();

    gdeActingAs(Role::Admin);

    test()->getJson('/api/v1/app/deliveries/'.$shipmentId.'/evidence')
        ->assertOk()
        ->assertJsonStructure(['data' => [['kind', 'url']]]);
});
