<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Labels\Application\Contract\LabelUnitResolver;
use Logistics\Labels\Application\ReadModel\LabelUnitView;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Alcance de GET /app/labels/{labelId}/resolve: la resolución adjunta PII del cliente (nombre, documento,
 * teléfono) del envío de la etiqueta. El parámetro es el ULID de la etiqueta (el middleware `order.scope` no
 * puede resolverlo), así que el alcance se aplica en el controller: quien está fuera de alcance (ciudad / nodo
 * / asignación) recibe 403 `out_of_scope_city` SIN la PII; oficina y la ciudad del envío la ven. Contra
 * PostgreSQL (base logistics_test).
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
function lruActingAs(Role $role, array $links = []): User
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
function lruNode(string $type, string $department): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => 'LRU-'.Str::upper(Str::random(8)),
        'name' => $type.' '.$department,
        'type' => $type,
        'department' => $department,
        'lat' => -17.0,
        'lng' => -65.0,
        'status' => 'active',
    ]);

    return $id;
}

/**
 * Crea un envío de santa_cruz y liga el resolver de etiquetas a una vista que apunta a ese envío, de modo
 * que `labels/{labelId}/resolve` resuelva a él y adjunte su PII real. Devuelve el ShipmentRecord.
 */
function lruShipmentResolvedByLabel(string $labelId): ShipmentRecord
{
    $origin = lruNode('distribution_center', 'santa_cruz');
    $destination = lruNode('store', 'santa_cruz');

    $shipment = ShipmentRecord::factory()->forNode($destination)->create([
        'origin_node_id' => $origin,
        'status' => 'PLANNED',
    ]);

    // El resolver (Infrastructure) resuelve la etiqueta al bulto/envío reales; acá se sustituye por una vista
    // determinista que apunta al envío creado, para ejercitar la guarda de alcance del controller.
    app()->instance(LabelUnitResolver::class, new class($labelId, $shipment->id) implements LabelUnitResolver
    {
        public function __construct(
            private readonly string $labelId,
            private readonly string $shipmentId,
        ) {}

        public function resolve(string $labelId): LabelUnitView
        {
            return new LabelUnitView(
                labelId: $this->labelId,
                resolved: true,
                unitId: (string) Str::uuid7(),
                shipmentId: $this->shipmentId,
                sku: 'LG-GT32WPP',
                productName: 'Refrigerador',
                lineNumber: 1,
                unitIndex: 1,
                unitTotal: 1,
                pieceIndex: 1,
                pieceTotal: 1,
            );
        }
    });

    return $shipment;
}

it('el usuario fuera de alcance recibe 403 y la resolución no filtra la PII del cliente', function (): void {
    $labelId = (string) Str::ulid();
    $shipment = lruShipmentResolvedByLabel($labelId);

    lruActingAs(Role::Planificador, ['city' => 'la_paz']);

    $denied = test()->getJson('/api/v1/app/labels/'.$labelId.'/resolve')
        ->assertStatus(403)
        ->assertJsonPath('status', 403)
        ->assertJsonPath('code', 'out_of_scope_city')
        ->assertJsonPath('error.code', 'out_of_scope_city');

    expect($denied->json('detail'))->toBeString()->not->toBe('')
        ->and($denied->json('error.message'))->toBe($denied->json('detail'))
        // Ningún dato del cliente viaja en el 403.
        ->and($denied->json('customer_name'))->toBeNull()
        ->and($denied->json('customer_document_id'))->toBeNull()
        ->and($denied->json('customer_phone'))->toBeNull();

    expect($denied->getContent())->not->toContain($shipment->customer_name);
});

it('la ciudad del envío resuelve la etiqueta con la PII del cliente', function (): void {
    $labelId = (string) Str::ulid();
    $shipment = lruShipmentResolvedByLabel($labelId);

    lruActingAs(Role::Planificador, ['city' => 'santa_cruz']);

    test()->getJson('/api/v1/app/labels/'.$labelId.'/resolve')
        ->assertOk()
        ->assertJsonPath('resolved', true)
        ->assertJsonPath('shipment_id', $shipment->id)
        ->assertJsonPath('customer_name', $shipment->customer_name)
        ->assertJsonPath('customer_phone', $shipment->customer_phone);
});

it('la oficina (admin) resuelve la etiqueta de cualquier envío', function (): void {
    $labelId = (string) Str::ulid();
    $shipment = lruShipmentResolvedByLabel($labelId);

    lruActingAs(Role::Admin);

    test()->getJson('/api/v1/app/labels/'.$labelId.'/resolve')
        ->assertOk()
        ->assertJsonPath('customer_name', $shipment->customer_name);
});
