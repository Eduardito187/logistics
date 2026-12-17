<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierTripFactory;
use Logistics\Carriers\Presentation\Filament\Resources\CarrierTripResource;
use Logistics\Carriers\Presentation\Filament\Resources\CarrierTripResource\Pages\CreateCarrierTrip;
use Logistics\Carriers\Presentation\Filament\Resources\CarrierTripResource\Pages\ListCarrierTrips;
use Logistics\Carriers\Presentation\Filament\Resources\CarrierTripResource\Pages\ViewCarrierTrip;

/**
 * Cobertura de la presentación Filament de viajes de transportista (CarrierTripResource) y sus piezas de UI
 * (CarrierTripSchema, TripLookups). Montar cada página Livewire ejecuta table()/form()/infolist(); el
 * detalle usa una carga real (viaje + envíos + líneas + unidades) para ejercitar TripLookups::load y los
 * valores legibles (nodos, productos nombre + SKU), nunca UUIDs.
 *
 * Corre contra logistics_test (RefreshDatabase); se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
    $this->withoutVite();
});

/**
 * Inserta un nodo de red y devuelve su id (para resolver nombres legibles de corredor/destino).
 */
function coverageTripNode(string $code, string $name): string
{
    $id = Str::uuid7()->toString();
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => $code,
        'name' => $name,
        'type' => 'cd',
        'lat' => -16.5,
        'lng' => -68.15,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/**
 * Inserta un envío completo (cabecera + línea + unidad) y devuelve su id.
 */
function coverageTripShipment(string $destinationNodeId): string
{
    $shipmentId = Str::uuid7()->toString();
    $lineId = Str::uuid7()->toString();

    DB::table('shipments')->insert([
        'id' => $shipmentId,
        'source' => 'sap',
        'external_id' => 'EXT-'.Str::upper(Str::random(6)),
        'order_reference' => '100777',
        'customer_name' => 'Cliente de Prueba',
        'address_text' => 'Av. Siempre Viva 123',
        'address_confidence' => 80,
        'address_confidence_level' => 'high',
        'destination_node_id' => $destinationNodeId,
        'status' => 'received',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('shipment_lines')->insert([
        'id' => $lineId,
        'shipment_id' => $shipmentId,
        'sku' => 'SKU-123',
        'product_name' => 'Refrigerador 300L',
        'quantity' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('shipment_units')->insert([
        'id' => Str::uuid7()->toString(),
        'shipment_id' => $shipmentId,
        'line_id' => $lineId,
        'unit_index' => 1,
        'unit_total' => 2,
        'piece_index' => 1,
        'piece_total' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $shipmentId;
}

it('renderiza el listado de viajes de transportista', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Transportes Ruta Sur']);
    CarrierTripFactory::new()->forCarrier($carrier->id)->create();

    Livewire::test(ListCarrierTrips::class)->assertOk();
});

it('renderiza el alta de viaje de transportista con nodos buscables', function (): void {
    // El alta necesita al menos un transportista activo y nodos para poblar los selects de corredor.
    CarrierFactory::new()->create(['name' => 'Transportes Altiplano']);
    coverageTripNode('CD-LPZ', 'Centro La Paz');
    coverageTripNode('CD-SCZ', 'Centro Santa Cruz');

    Livewire::test(CreateCarrierTrip::class)->assertOk();
});

it('renderiza el detalle de un viaje con su carga (envíos y productos)', function (): void {
    $origen = coverageTripNode('CD-LPZ', 'Centro La Paz');
    $destino = coverageTripNode('CD-SCZ', 'Centro Santa Cruz');

    $carrier = CarrierFactory::new()->create(['name' => 'Transportes Carga Pesada']);
    $trip = CarrierTripFactory::new()
        ->forCarrier($carrier->id)
        ->onCorridor($origen, $destino)
        ->inStatus('scheduled')
        ->create();

    $shipmentId = coverageTripShipment($destino);
    DB::table('carrier_trip_shipments')->insert([
        'trip_id' => $trip->id,
        'shipment_id' => $shipmentId,
        'position' => 0,
        'created_at' => now(),
    ]);

    Livewire::test(ViewCarrierTrip::class, ['record' => $trip->id])
        ->assertOk()
        ->assertSee('Centro Santa Cruz')
        ->assertSee('Refrigerador 300L');
});

it('inicia un viaje programado desde la acción de fila', function (): void {
    $origen = coverageTripNode('CD-ARR', 'Centro Arranque');
    $destino = coverageTripNode('CD-DST', 'Centro Destino');

    $carrier = CarrierFactory::new()->create(['name' => 'Transportes Arranque']);
    $trip = CarrierTripFactory::new()
        ->forCarrier($carrier->id)
        ->onCorridor($origen, $destino)
        ->inStatus('scheduled')
        ->create();

    // start() exige al menos un envío asignado al viaje; lo vinculamos como en el detalle.
    DB::table('carrier_trip_shipments')->insert([
        'trip_id' => $trip->id,
        'shipment_id' => coverageTripShipment($destino),
        'position' => 0,
        'created_at' => now(),
    ]);

    Livewire::test(ListCarrierTrips::class)
        ->callTableAction('start', $trip->id)
        ->assertHasNoTableActionErrors();

    expect(DB::table('carrier_trips')->where('id', $trip->id)->value('status'))->toBe('in_progress');
});

it('construye las acciones de carga (agregar/quitar envíos y cancelar) del recurso', function (): void {
    // Estas acciones se montan desde la ficha 360 del transportista; acá se cubre su construcción
    // (schema, visibilidad, etiquetas) sin driver el formulario, que no es driveable en test.
    expect(CarrierTripResource::addShipmentsAction())->toBeInstanceOf(Action::class)
        ->and(CarrierTripResource::removeShipmentAction())->toBeInstanceOf(Action::class)
        ->and(CarrierTripResource::cancelAction())->toBeInstanceOf(Action::class);
});

it('cierra un viaje en ruta desde la acción de fila', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Transportes Cierre']);
    $trip = CarrierTripFactory::new()->forCarrier($carrier->id)->inStatus('in_progress')->create();

    Livewire::test(ListCarrierTrips::class)
        ->callTableAction('close', $trip->id)
        ->assertHasNoTableActionErrors();

    expect(DB::table('carrier_trips')->where('id', $trip->id)->value('status'))->toBe('closed');
});
