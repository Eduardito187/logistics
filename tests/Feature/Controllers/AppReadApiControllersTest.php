<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Models\User;
use App\Models\UserRole;
use Laravel\Sanctum\Sanctum;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Lecturas de la puerta app: "dónde está" un SKU (warehouse/locations) e itinerario multi-tramo de un envío.
 */
beforeEach(function (): void {
    $this->withoutMiddleware(EnsureDeviceToken::class);
});

function appAdmin(): User
{
    $user = User::factory()->create();
    UserRole::create(['user_id' => $user->id, 'role' => Role::Admin]);

    return $user;
}

it('warehouse/locations valida el sku y devuelve data + meta', function (): void {
    Sanctum::actingAs(appAdmin());

    // Sin SKU: 422.
    $this->getJson('/api/v1/app/warehouse/locations')->assertStatus(422);

    // Con SKU (sin ubicaciones sembradas): 200 con envelope vacío.
    $this->getJson('/api/v1/app/warehouse/locations?sku=SKU-NOPE')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);
});

it('shipments/{id}/legs devuelve 404 para un envío inexistente', function (): void {
    Sanctum::actingAs(appAdmin());

    $this->getJson('/api/v1/app/shipments/'.Uuid::generate()->value.'/legs')
        ->assertStatus(404)
        ->assertJsonPath('code', 'not_found');
});

it('shipments/{id}/legs devuelve el itinerario de un envío en alcance (admin)', function (): void {
    $shipment = ShipmentRecord::factory()->create(['external_id' => 'ITIN-1', 'order_reference' => 'ITIN-1']);
    Sanctum::actingAs(appAdmin());

    $this->getJson('/api/v1/app/shipments/'.$shipment->id.'/legs')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['count', 'shipment_id']]);
});
