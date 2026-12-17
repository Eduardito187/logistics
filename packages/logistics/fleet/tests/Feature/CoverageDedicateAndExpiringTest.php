<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Logistics\Fleet\Application\Command\DedicateVehicle\DedicateVehicle;
use Logistics\Fleet\Database\Factories\FleetDocumentFactory;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Fleet\Domain\Exception\FleetException;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\VehicleModel;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de piezas de fleet que estaban en 0%: el command DedicateVehicle (dedicar/levantar), el
 * comando de consola de alertas de vencimiento y el controller HTTP de documentos por vencer. Se despacha
 * por el CommandBus y se ejercitan las rutas reales; no busca cazar bugs, solo ejercita el código.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

// --- DedicateVehicle (Application/Command) ---------------------------------------------------------

it('dedica un vehículo a un cliente corporativo y persiste la dedicación', function (): void {
    $vehicle = VehicleFactory::new()->create();
    $vehicleId = (string) $vehicle->getKey();
    $customerId = Uuid::generate()->value; // uuid válido: la columna es de tipo uuid.

    app(CommandBus::class)->dispatch(new DedicateVehicle(
        vehicleId: $vehicleId,
        customerId: $customerId,
        customerName: 'ACME Corp',
    ));

    $row = VehicleModel::query()->findOrFail($vehicleId);

    expect($row->dedicated_customer_id)->toBe($customerId)
        ->and($row->dedicated_customer_name)->toBe('ACME Corp');
});

it('levanta la dedicación cuando el cliente llega vacío', function (): void {
    $vehicle = VehicleFactory::new()->create();
    $vehicleId = (string) $vehicle->getKey();

    app(CommandBus::class)->dispatch(new DedicateVehicle(
        vehicleId: $vehicleId,
        customerId: Uuid::generate()->value,
        customerName: 'Temporal',
    ));

    app(CommandBus::class)->dispatch(new DedicateVehicle(
        vehicleId: $vehicleId,
        customerId: null,
    ));

    $row = VehicleModel::query()->findOrFail($vehicleId);

    expect($row->dedicated_customer_id)->toBeNull()
        ->and($row->dedicated_customer_name)->toBeNull();
});

it('falla al dedicar un vehículo inexistente', function (): void {
    app(CommandBus::class)->dispatch(new DedicateVehicle(
        vehicleId: Uuid::generate()->value,
        customerId: Uuid::generate()->value,
        customerName: 'Fantasma',
    ));
})->throws(FleetException::class);

// --- AlertExpiringDocumentsCommand (Presentation/Console) ------------------------------------------

it('corre el barrido de alertas de vencimiento de documentos y termina con éxito', function (): void {
    // Un documento ya vencido para que el barrido tenga algo que reportar.
    FleetDocumentFactory::new()->create(['expires_on' => '2020-01-01']);

    expect($this->artisan('logistics:fleet:document-alerts')->run())->toBe(0);
});

// --- ExpiringDocumentController (Presentation/Http) ------------------------------------------------

it('lista los documentos por vencer con el parámetro de días', function (): void {
    FleetDocumentFactory::new()->create(['expires_on' => '2026-12-20']);

    $this->getJson(route('api.v1.app.fleet.expiring-documents.index', ['days' => 30]))
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('rechaza el tablero de vencimientos sin el parámetro de días', function (): void {
    $this->getJson(route('api.v1.app.fleet.expiring-documents.index'))
        ->assertStatus(422);
});
