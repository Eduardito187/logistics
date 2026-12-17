<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Planning\Application\Command\SetShipmentRequirement\SetShipmentRequirement;
use Logistics\Planning\Application\Command\SetVehicleRestrictions\SetVehicleRestrictions;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\ShipmentRequirementRecord;
use Logistics\Planning\Infrastructure\Persistence\Eloquent\VehicleRestrictionRecord;
use Logistics\Planning\Presentation\Filament\ShipmentRequirementResource;
use Logistics\Planning\Presentation\Filament\ShipmentRequirementResource\Pages\CreateShipmentRequirement;
use Logistics\Planning\Presentation\Filament\ShipmentRequirementResource\Pages\EditShipmentRequirement;
use Logistics\Planning\Presentation\Filament\ShipmentRequirementResource\Pages\ListShipmentRequirements;
use Logistics\Planning\Presentation\Filament\VehicleRestrictionResource;
use Logistics\Planning\Presentation\Filament\VehicleRestrictionResource\Pages\CreateVehicleRestriction;
use Logistics\Planning\Presentation\Filament\VehicleRestrictionResource\Pages\EditVehicleRestriction;
use Logistics\Planning\Presentation\Filament\VehicleRestrictionResource\Pages\ListVehicleRestrictions;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Cobertura de los recursos Filament de restricciones de ruteo de planificación (R-04): requisitos por
 * envío y restricciones por camión. Montar cada página Livewire corre las definiciones de
 * table()/form()/schema() y los closures de columnas; con una fila real por recurso se evalúan además las
 * etiquetas humanas (envío por referencia, camión por placa). También se ejercitan los helpers estáticos
 * puros (commandFrom/tags/decimal). Patrón B del brief. No caza bugs: ejercita código.
 *
 * Corre contra logistics_test; se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('renderiza el listado de requisitos de envío vacío', function (): void {
    Livewire::test(ListShipmentRequirements::class)->assertOk();
});

it('renderiza el listado de requisitos de envío con una fila', function (): void {
    $shipment = ShipmentRecord::factory()->create();
    ShipmentRequirementRecord::query()->create([
        'shipment_id' => $shipment->id,
        'load_type' => 'fragile',
        'zone' => 'north',
        'height_m' => '1.80',
        'weight_kg' => '120.50',
    ]);

    Livewire::test(ListShipmentRequirements::class)->assertOk();
});

it('renderiza el alta y la edición de un requisito de envío', function (): void {
    $shipment = ShipmentRecord::factory()->create();
    $record = ShipmentRequirementRecord::query()->create([
        'shipment_id' => $shipment->id,
        'load_type' => 'bulky',
    ]);

    Livewire::test(CreateShipmentRequirement::class)->assertOk();
    Livewire::test(EditShipmentRequirement::class, ['record' => $record->getKey()])->assertOk();
});

it('arma el comando y busca envíos por referencia en el recurso de requisitos', function (): void {
    $shipment = ShipmentRecord::factory()->create(['order_reference' => 'ORD-REQ-1']);

    $command = ShipmentRequirementResource::commandFrom($shipment->id, [
        'load_type' => 'fragile',
        'zone' => 'north',
        'height_m' => '2.1',
        'weight_kg' => '80',
    ]);

    expect($command)->toBeInstanceOf(SetShipmentRequirement::class)
        ->and($command->shipmentId)->toBe($shipment->id)
        ->and($command->loadType)->toBe('fragile')
        ->and($command->zone)->toBe('north')
        ->and($command->heightM)->toBe(2.1)
        ->and($command->weightKg)->toBe(80.0);

    $results = ShipmentRequirementResource::shipmentSearch('ORD-REQ-1');
    expect($results)->toHaveKey($shipment->id)
        ->and(ShipmentRequirementResource::shipmentLabel($shipment))->toContain('ORD-REQ-1')
        ->and(ShipmentRequirementResource::shipmentLabel(null))->toBeNull();
});

it('renderiza el listado de restricciones de camión vacío', function (): void {
    Livewire::test(ListVehicleRestrictions::class)->assertOk();
});

it('renderiza el listado de restricciones de camión con una fila', function (): void {
    $vehicle = VehicleFactory::new()->create();
    VehicleRestrictionRecord::query()->create([
        'vehicle_id' => $vehicle->id,
        'allowed_load_types' => ['fragile'],
        'allowed_zones' => ['north'],
        'forbidden_zones' => ['south'],
        'max_height_m' => '2.50',
        'max_weight_kg' => '1000.00',
    ]);

    Livewire::test(ListVehicleRestrictions::class)->assertOk();
});

it('renderiza el alta y la edición de una restricción de camión', function (): void {
    $vehicle = VehicleFactory::new()->create();
    $record = VehicleRestrictionRecord::query()->create([
        'vehicle_id' => $vehicle->id,
        'allowed_load_types' => ['bulky'],
    ]);

    Livewire::test(CreateVehicleRestriction::class)->assertOk();
    Livewire::test(EditVehicleRestriction::class, ['record' => $record->getKey()])->assertOk();
});

it('arma el comando y normaliza etiquetas/decimales en el recurso de restricciones', function (): void {
    $vehicle = VehicleFactory::new()->create(['plate' => 'TEST-123']);

    $command = VehicleRestrictionResource::commandFrom($vehicle->id, [
        'allowed_load_types' => ['fragile', ' ', 'bulky'],
        'allowed_zones' => [],
        'forbidden_zones' => ['south'],
        'max_height_m' => '3.2',
        'max_weight_kg' => 'no-es-numero',
    ]);

    expect($command)->toBeInstanceOf(SetVehicleRestrictions::class)
        ->and($command->vehicleId)->toBe($vehicle->id)
        ->and($command->allowedLoadTypes)->toBe(['fragile', 'bulky'])
        ->and($command->allowedZones)->toBeNull()
        ->and($command->forbiddenZones)->toBe(['south'])
        ->and($command->maxHeightM)->toBe(3.2)
        ->and($command->maxWeightKg)->toBeNull();

    expect(VehicleRestrictionResource::tags('no-array'))->toBeNull()
        ->and(VehicleRestrictionResource::decimal('1.5'))->toBe(1.5)
        ->and(VehicleRestrictionResource::decimal(null))->toBeNull()
        ->and(VehicleRestrictionResource::vehicleSearch('TEST-123'))->toHaveKey($vehicle->id)
        ->and(VehicleRestrictionResource::vehiclePlate($vehicle->id))->toBe('TEST-123');
});
