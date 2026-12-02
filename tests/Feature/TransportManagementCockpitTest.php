<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Pages\TransportManagement;
use App\Models\User;
use App\Support\Cockpit\TransportBoard;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierTripFactory;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\SettlementFactory;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\FleetOps\Infrastructure\Persistence\Eloquent\Factory\DepartureFactory;
use Logistics\FleetOps\Infrastructure\Persistence\Eloquent\Factory\RefuelFactory;

// Cockpit de gestión de transporte (TMS 3.4): unifica flota propia (costo TCO + salidas) y tercerizada
// (viajes + liquidaciones) en una sola vista de SOLO lectura, con totales combinados. Se verifica el render,
// el gating a oficina (admin/supervisor) y que el tablero SUME el costo propio y el de tercero.
beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Siembra un viaje de flota PROPIA (vehículo + carga de combustible + salida retornada) y uno TERCERIZADO
 * (transportista + viaje + liquidación aprobada), ambos dentro del período por defecto (30 días).
 *
 * @return array{own_cost_cents: int, carrier_cost_cents: int, plate: string, carrier_name: string}
 */
function tmsSeedTransport(): array
{
    // ── Flota propia ──
    $vehicle = VehicleFactory::new()->create();
    $vehicleId = (string) $vehicle->id;
    $plate = (string) $vehicle->plate;

    $ownCostCents = 120_000; // 1,200.00 BOB de combustible, sin mantenimiento ni gastos.
    RefuelFactory::new()->forVehicle($vehicleId)->create([
        'total_cost_cents' => $ownCostCents,
        'currency' => 'BOB',
        'refueled_at' => now(),
    ]);
    DepartureFactory::new()->forVehicle($vehicleId)->returned(120)->create([
        'destination' => 'Santa Cruz',
        'departed_at' => now(),
    ]);

    // ── Tercerizado ──
    $carrier = CarrierFactory::new()->create(['name' => 'Trans Andina SRL']);
    $carrierId = (string) $carrier->id;

    CarrierTripFactory::new()->forCarrier($carrierId)->create([
        'scheduled_at' => now(),
        'status' => 'closed',
        'shipments_count' => 3,
    ]);

    $carrierCostCents = 500_000; // 5,000.00 BOB liquidados (aprobada, no objetada).
    SettlementFactory::new()->forCarrier($carrierId)->approved()->create([
        'period' => now()->format('Y-m'),
        'amount_cents' => $carrierCostCents,
        'currency' => 'BOB',
    ]);

    return [
        'own_cost_cents' => $ownCostCents,
        'carrier_cost_cents' => $carrierCostCents,
        'plate' => $plate,
        'carrier_name' => 'Trans Andina SRL',
    ];
}

it('renderiza el cockpit de gestión de transporte', function (): void {
    tmsSeedTransport();

    Livewire::test(TransportManagement::class)->assertOk();
});

it('suma el costo de flota propia y el tercerizado en los totales', function (): void {
    $seed = tmsSeedTransport();

    $board = app(TransportBoard::class)->overview(30);

    expect($board['own']['cost_cents'])->toBe($seed['own_cost_cents'])
        ->and($board['own']['trips'])->toBe(1)
        ->and($board['carrier']['cost_cents'])->toBe($seed['carrier_cost_cents'])
        ->and($board['carrier']['trips'])->toBe(1)
        ->and($board['totals']['cost_cents'])->toBe($seed['own_cost_cents'] + $seed['carrier_cost_cents'])
        ->and($board['totals']['trips'])->toBe(2);
});

it('muestra el vehículo por placa y el transportista por nombre (nunca UUID) en los tracks', function (): void {
    $seed = tmsSeedTransport();

    $board = app(TransportBoard::class)->overview(30);

    $ownTitles = array_column($board['own']['tracks'], 'title');
    $carrierTitles = array_column($board['carrier']['tracks'], 'title');

    expect($ownTitles)->toContain($seed['plate'])
        ->and($carrierTitles)->toContain($seed['carrier_name']);
});

it('gatea el cockpit a oficina (admin/supervisor), no a roles de campo', function (): void {
    expect(TransportManagement::canAccess())->toBeTrue();

    $supervisor = User::factory()->create();
    $supervisor->assignRole(Role::Supervisor);
    $this->actingAs($supervisor);
    expect(TransportManagement::canAccess())->toBeTrue();

    $driver = User::factory()->create();
    $driver->assignRole(Role::Chofer);
    $this->actingAs($driver);
    expect(TransportManagement::canAccess())->toBeFalse();
});
