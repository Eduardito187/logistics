<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\ValueObject\OrderSource;
use Logistics\Shipments\Domain\ValueObject\SourceReference;

/*
| Cobertura de los comandos de consola del itinerario: backfill-legs (crea el tramo inicial de los envíos
| sin tramos) y rebuild-itineraries (reconstruye el itinerario de todos los envíos por BuildShipmentItinerary).
| Ambos: simulación por defecto y `--force` aplica; idempotentes y por lotes. Contra PostgreSQL (logistics_test).
*/

beforeEach(function (): void {
    $this->shipments = app(ShipmentRepository::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Siembra un pedido recibido y devuelve su id interno. */
function seedShipmentForConsole(string $externalId): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'STORE',
        externalId: $externalId,
        customerName: 'Cliente Consola',
        addressText: 'Av. Camacho 1000, La Paz',
        addressReference: null,
        lat: -16.5,
        lng: -68.15,
        lines: [new ShipmentLineInput('SKU-CON-1', 'Refrigerador', 1)],
    ));

    $shipment = app(ShipmentRepository::class)->findBySourceReference(
        SourceReference::of(OrderSource::Store, $externalId),
    );

    return $shipment?->id()->toString() ?? throw new RuntimeException("envío no encontrado: {$externalId}");
}

it('backfill-legs en simulación no crea tramos', function (): void {
    $id = seedShipmentForConsole('CON-BL-SIM-'.uniqid());
    DB::table('shipment_legs')->where('shipment_id', $id)->delete();

    $this->artisan('logistics:shipments:backfill-legs')->assertSuccessful();

    expect(DB::table('shipment_legs')->where('shipment_id', $id)->count())->toBe(0);
});

it('backfill-legs --force crea el tramo inicial de un envío sin tramos', function (): void {
    $id = seedShipmentForConsole('CON-BL-'.uniqid());
    // Nos aseguramos de que arranque sin tramos (el reactor del outbox corre aparte).
    DB::table('shipment_legs')->where('shipment_id', $id)->delete();

    $this->artisan('logistics:shipments:backfill-legs', ['--force' => true])->assertSuccessful();

    $leg = DB::table('shipment_legs')->where('shipment_id', $id)->first();
    expect($leg)->not->toBeNull()
        ->and((int) $leg->seq)->toBe(1)
        ->and($leg->haulage_mode)->toBe('own_fleet');
});

it('rebuild-itineraries corre en simulación y con --force sin fallar', function (): void {
    seedShipmentForConsole('CON-RB-'.uniqid());

    expect($this->artisan('logistics:shipments:rebuild-itineraries')->run())->toBe(0);
    expect($this->artisan('logistics:shipments:rebuild-itineraries', ['--force' => true])->run())->toBe(0);
});
