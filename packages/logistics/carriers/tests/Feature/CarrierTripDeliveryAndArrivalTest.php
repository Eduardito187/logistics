<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Carriers\Application\Command\ScheduleCarrierTrip\ScheduleCarrierTrip;
use Logistics\Carriers\Application\Command\StartCarrierTrip\StartCarrierTrip;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * POD por envío del tercerizado (OLA 2.1) y llegada a la ciudad (OLA 2.2):
 *   POST /app/carriers/trips/{tripId}/shipments/{shipmentId}/delivery
 *   POST /app/carriers/trips/{tripId}/arrived
 *
 * Alcance server-side por EnsureCarrierScope (modo trip): el transportista opera SOLO sus viajes; ajeno →
 * 403; oficina opera todos. Ambas acciones son idempotentes. Contra PostgreSQL (logistics_test).
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function cpodActingAs(Role $role, ?string $carrierId = null): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->forceFill(['carrier_id' => $carrierId])->save();
    test()->actingAs($user, 'sanctum');

    return $user;
}

function cpodShipment(string $externalId): string
{
    $shipmentId = Str::uuid7()->toString();
    $lineId = Str::uuid7()->toString();

    DB::table('shipments')->insert([
        'id' => $shipmentId,
        'source' => 'test',
        'external_id' => $externalId,
        'order_reference' => 'ORD-'.$externalId,
        'customer_name' => 'Cliente '.$externalId,
        'address_text' => 'Av. Siempre Viva 123',
        'address_confidence' => 90,
        'address_confidence_level' => 'high',
        'status' => 'accepted',
        'destination_node_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('shipment_lines')->insert([
        'id' => $lineId,
        'shipment_id' => $shipmentId,
        'sku' => 'SKU-'.$externalId,
        'product_name' => 'Heladera Samsung',
        'quantity' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $shipmentId;
}

/**
 * Programa un viaje con su carga y lo inicia (en ruta). Devuelve su id.
 *
 * @param list<string> $shipmentIds
 */
function cpodStartedTrip(string $carrierId, array $shipmentIds): string
{
    $tripId = Str::uuid7()->toString();
    $bus = app(CommandBus::class);
    $bus->dispatch(new ScheduleCarrierTrip(
        carrierId: $carrierId,
        corridorFrom: 'CD-SCZ',
        corridorTo: 'CD-LPZ',
        scheduledAt: '2026-11-13T08:00:00-04:00',
        reference: 'MAN-'.substr($tripId, -4),
        shipmentIds: $shipmentIds,
        tripId: $tripId,
    ));
    $bus->dispatch(new StartCarrierTrip(tripId: $tripId, actorId: '1'));

    return $tripId;
}

it('el tercerizado registra la entrega de un envío con foto + hora; es idempotente y no cierra el viaje', function (): void {
    $carrier = CarrierFactory::new()->create();
    $shipment = cpodShipment('EXT-POD-1');
    $tripId = cpodStartedTrip($carrier->id, [$shipment]);

    cpodActingAs(Role::Transportista, $carrier->id);

    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/shipments/{$shipment}/delivery", [
        'photo_url' => 'https://evidence.dismac.test/pod.jpg',
        'evidence_id' => 'EV-1',
        'delivered_at' => '2026-11-13T12:30:00+00:00',
    ])
        ->assertOk()
        ->assertJsonPath('data.trip_id', $tripId)
        // No cierra el viaje entero: sigue en ruta.
        ->assertJsonPath('data.status', 'in_progress');

    expect(DB::table('carrier_trip_deliveries')->where('trip_id', $tripId)->where('shipment_id', $shipment)->count())->toBe(1)
        ->and(DB::table('outbox_messages')->where('aggregate_id', $tripId)->where('event_name', 'carriers.carrier_shipment_delivered')->count())->toBe(1);

    // Reintento: idempotente, sin fila ni evento duplicado.
    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/shipments/{$shipment}/delivery", [
        'photo_url' => 'https://evidence.dismac.test/pod.jpg',
    ])->assertOk();

    expect(DB::table('carrier_trip_deliveries')->where('trip_id', $tripId)->count())->toBe(1)
        ->and(DB::table('outbox_messages')->where('aggregate_id', $tripId)->where('event_name', 'carriers.carrier_shipment_delivered')->count())->toBe(1);
});

it('registrar la entrega de un envío ajeno al viaje es 422', function (): void {
    $carrier = CarrierFactory::new()->create();
    $shipment = cpodShipment('EXT-POD-2');
    $tripId = cpodStartedTrip($carrier->id, [$shipment]);
    $foreign = cpodShipment('EXT-POD-FOREIGN');

    cpodActingAs(Role::Transportista, $carrier->id);

    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/shipments/{$foreign}/delivery", [])
        ->assertStatus(422)
        ->assertJsonPath('code', 'business_rule_violation');

    expect(DB::table('carrier_trip_deliveries')->where('trip_id', $tripId)->count())->toBe(0);
});

it('otro transportista no puede registrar la entrega en un viaje ajeno (403)', function (): void {
    $owner = CarrierFactory::new()->create();
    $intruder = CarrierFactory::new()->create();
    $shipment = cpodShipment('EXT-POD-3');
    $tripId = cpodStartedTrip($owner->id, [$shipment]);

    cpodActingAs(Role::Transportista, $intruder->id);

    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/shipments/{$shipment}/delivery", [])
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});

it('el tercerizado marca la llegada del viaje; es idempotente y usa la hora dada', function (): void {
    $carrier = CarrierFactory::new()->create();
    $shipment = cpodShipment('EXT-ARR-1');
    $tripId = cpodStartedTrip($carrier->id, [$shipment]);

    cpodActingAs(Role::Transportista, $carrier->id);

    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/arrived", [
        'destination_municipality' => 'Santa Cruz de la Sierra',
        'arrived_at' => '2026-11-13T16:00:00+00:00',
    ])
        ->assertOk()
        ->assertJsonPath('data.trip_id', $tripId)
        ->assertJsonPath('data.status', 'in_progress');

    expect(DB::table('outbox_messages')->where('aggregate_id', $tripId)->where('event_name', 'carriers.carrier_trip_arrived')->count())->toBe(1)
        ->and(DB::table('carrier_trips')->where('id', $tripId)->value('destination_municipality'))->toBe('Santa Cruz de la Sierra');

    // Reintento: idempotente, sin evento duplicado.
    $this->postJson("/api/v1/app/carriers/trips/{$tripId}/arrived", [])->assertOk();

    expect(DB::table('outbox_messages')->where('aggregate_id', $tripId)->where('event_name', 'carriers.carrier_trip_arrived')->count())->toBe(1);
});

it('marcar la llegada de un viaje inexistente es 404', function (): void {
    cpodActingAs(Role::Supervisor);

    $this->postJson('/api/v1/app/carriers/trips/'.Str::uuid7()->toString().'/arrived', [])
        ->assertNotFound();
});
