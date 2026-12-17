<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Logistics\Carriers\Domain\ValueObject\CarrierId;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\TariffFactory;

/**
 * Cobertura de los tres endpoints de LECTURA de tarifas del contexto carriers que estaban en 0% (no los
 * tocaba ninguna prueba): la tarifa de un corredor/clase (GET /app/carriers/{carrierId}/tariff), la tarifa
 * más barata de un corredor (GET /app/carriers/tariffs/cheapest) y la asignación por volumen
 * (GET /app/carriers/assignment). Cada ruta atraviesa su controller → QueryBus → QueryHandler
 * (GetTariffForCorridorHandler / CheapestCarrierForCorridorHandler / AssignCarrierForVolumeHandler) →
 * TariffRepository → TariffView/AssignmentView (toArray con nombre legible del transportista).
 *
 * También ejercita el alcance server-side (EnsureCarrierScope): `tariff` es MODE_CARRIER (el transportista
 * solo la suya; oficina pasa), `cheapest` y `assignment` son MODE_OFFICE (reservados a oficina).
 *
 * Se desactivan solo la guarda de dispositivo e idempotencia (auth:sanctum y el alcance quedan activos),
 * igual que CarrierCorridorsAndSettlementPeriodTest. Corre contra logistics_test (RefreshDatabase).
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
});

/**
 * Autentica un usuario con el rol dado (y opcionalmente ligado a un transportista) por el guard sanctum.
 */
function carrierTariffActingAs(Role $role, ?string $carrierId = null): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->forceFill(['carrier_id' => $carrierId])->save();
    test()->actingAs($user, 'sanctum');

    return $user;
}

// --- GET /app/carriers/{carrierId}/tariff (MODE_CARRIER) -------------------------------------------

it('la oficina lee la tarifa de un transportista para un corredor y clase, con nombre legible', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Andina Logística']);
    TariffFactory::new()
        ->forCarrier($carrier->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')
        ->forVehicleClass('trailer')
        ->priced(150_000)
        ->create();

    carrierTariffActingAs(Role::Admin);

    $this->getJson("/api/v1/app/carriers/{$carrier->id}/tariff?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&vehicle_class=trailer")
        ->assertOk()
        ->assertJsonPath('data.carrier_id', $carrier->id)
        ->assertJsonPath('data.carrier_name', 'Andina Logística')
        ->assertJsonPath('data.vehicle_class', 'trailer')
        ->assertJsonPath('data.price_cents', 150_000)
        ->assertJsonPath('data.corridor_from', 'cd-santa-cruz');
});

it('devuelve 404 si no hay tarifa para el corredor y clase pedidos', function (): void {
    $carrier = CarrierFactory::new()->create();

    carrierTariffActingAs(Role::Admin);

    $this->getJson("/api/v1/app/carriers/{$carrier->id}/tariff?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&vehicle_class=truck")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'tariff_not_found');
});

it('el transportista lee la suya pero no la de otro (403 por alcance)', function (): void {
    $mine = CarrierFactory::new()->create(['name' => 'Transportes Propios']);
    $other = CarrierFactory::new()->create(['name' => 'Transportes Ajenos']);
    TariffFactory::new()
        ->forCarrier($mine->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')
        ->forVehicleClass('trailer')
        ->priced(120_000)
        ->create();

    carrierTariffActingAs(Role::Transportista, $mine->id);

    $this->getJson("/api/v1/app/carriers/{$mine->id}/tariff?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&vehicle_class=trailer")
        ->assertOk()
        ->assertJsonPath('data.price_cents', 120_000);

    // La tarifa de OTRO transportista (carrierId ajeno en la ruta) → 403.
    $this->getJson("/api/v1/app/carriers/{$other->id}/tariff?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&vehicle_class=trailer")
        ->assertForbidden();
});

// --- GET /app/carriers/tariffs/cheapest (MODE_OFFICE) ----------------------------------------------

it('la oficina obtiene la tarifa más barata del corredor comparando todos los transportistas', function (): void {
    $caro = CarrierFactory::new()->create(['name' => 'Flota Cara']);
    $barato = CarrierFactory::new()->create(['name' => 'Flota Barata']);
    TariffFactory::new()->forCarrier($caro->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')->forVehicleClass('trailer')->priced(300_000)->create();
    TariffFactory::new()->forCarrier($barato->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')->forVehicleClass('trailer')->priced(180_000)->create();

    carrierTariffActingAs(Role::Supervisor);

    $this->getJson('/api/v1/app/carriers/tariffs/cheapest?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd')
        ->assertOk()
        ->assertJsonPath('data.price_cents', 180_000)
        ->assertJsonPath('data.carrier_name', 'Flota Barata');
});

it('devuelve 404 cuando no hay ninguna tarifa en el corredor', function (): void {
    carrierTariffActingAs(Role::Admin);

    $this->getJson('/api/v1/app/carriers/tariffs/cheapest?corridor_from=cd-oruro&corridor_to=cd-potosi&corridor_type=cd_to_cd')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'tariff_not_found');
});

it('la tarifa más barata está reservada a oficina: el transportista recibe 403', function (): void {
    $carrier = CarrierFactory::new()->create();

    carrierTariffActingAs(Role::Transportista, $carrier->id);

    $this->getJson('/api/v1/app/carriers/tariffs/cheapest?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd')
        ->assertForbidden();
});

// --- GET /app/carriers/assignment (MODE_OFFICE) ----------------------------------------------------

it('asigna por volumen alto la clase tráiler con su tarifa más barata', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Consolida SRL']);
    TariffFactory::new()->forCarrier($carrier->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')->forVehicleClass('trailer')->priced(200_000)->create();
    TariffFactory::new()->forCarrier($carrier->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')->forVehicleClass('truck')->priced(90_000)->create();

    carrierTariffActingAs(Role::Admin);

    // 50 m³ ≥ 40 → tráiler; devuelve la tarifa más barata de ESA clase (200000), no la del camión.
    $this->getJson('/api/v1/app/carriers/assignment?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&volume_m3=50')
        ->assertOk()
        ->assertJsonPath('data.vehicle_class', 'trailer')
        ->assertJsonPath('data.tariff.vehicle_class', 'trailer')
        ->assertJsonPath('data.tariff.price_cents', 200_000);
});

it('asigna por volumen bajo la clase tercerizado y deja la tarifa en null si no hay ninguna', function (): void {
    $carrier = CarrierFactory::new()->create();
    // Solo hay tarifa de tráiler: para un volumen bajo (tercerizado) no hay tarifa de esa clase.
    TariffFactory::new()->forCarrier($carrier->id)
        ->forCorridor('cd-santa-cruz', 'cd-la-paz', 'cd_to_cd')->forVehicleClass('trailer')->priced(200_000)->create();

    carrierTariffActingAs(Role::Admin);

    // 5 m³ < 12 → tercerizado; sin tarifa de esa clase el tarifario embebido es null.
    $this->getJson('/api/v1/app/carriers/assignment?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&volume_m3=5')
        ->assertOk()
        ->assertJsonPath('data.vehicle_class', 'third_party')
        ->assertJsonPath('data.tariff', null);
});

it('la asignación por volumen está reservada a oficina: el transportista recibe 403', function (): void {
    $carrier = CarrierFactory::new()->create();

    carrierTariffActingAs(Role::Transportista, $carrier->id);

    $this->getJson('/api/v1/app/carriers/assignment?corridor_from=cd-santa-cruz&corridor_to=cd-la-paz&corridor_type=cd_to_cd&volume_m3=50')
        ->assertForbidden();
});
