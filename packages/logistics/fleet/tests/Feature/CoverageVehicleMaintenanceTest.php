<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\VehicleModel;

/**
 * Cobertura del endpoint «mandar a mantenimiento ahora» (POST /app/fleet/vehicles/{id}/send-to-maintenance)
 * de VehicleController::sendToMaintenance, que estaba en 0% (ninguna prueba lo tocaba). En UNA llamada abre
 * la orden de mantenimiento (comando ScheduleMaintenance de fleetops), deja el vehículo en estado
 * `maintenance` (ChangeVehicleStatus) y resuelve las paradas pendientes de su ruta del día.
 *
 * Acá se ejercita el camino sin ruta abierta (pendingStopsOf → lista vacía): el método recorre la
 * transacción y arma la respuesta con el conteo de paradas pendientes en cero. Se omite el middleware de
 * puerta y se autentica un admin, igual que CoverageWriteControllersTest. Corre contra logistics_test.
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

it('manda un vehículo a mantenimiento en una llamada y lo deja en estado maintenance', function (): void {
    $vehicle = VehicleFactory::new()->create(['status' => 'available']);
    $vehicleId = (string) $vehicle->getKey();

    $this->postJson("/api/v1/app/fleet/vehicles/{$vehicleId}/send-to-maintenance", [
        'type' => 'corrective',
        'workshop' => 'Taller Central',
        'note' => 'Ruido en la transmisión',
        'odometer_km' => 125000,
    ])
        ->assertStatus(200)
        ->assertJsonPath('data.vehicle_id', $vehicleId)
        ->assertJsonPath('data.new_status', 'maintenance')
        // Sin ruta abierta no hay paradas pendientes que reasignar.
        ->assertJsonPath('data.route.pending_stops', 0)
        ->assertJsonPath('data.route.reassigned_to_vehicle_id', null)
        ->assertJsonPath('data.route.reassigned', [])
        ->assertJsonPath('data.route.pending_reassignment', []);

    expect(VehicleModel::query()->whereKey($vehicleId)->value('status'))->toBe('maintenance');
});

it('usa valores por defecto (mantenimiento correctivo, ahora) con el cuerpo mínimo', function (): void {
    $vehicle = VehicleFactory::new()->create(['status' => 'available']);
    $vehicleId = (string) $vehicle->getKey();

    $this->postJson("/api/v1/app/fleet/vehicles/{$vehicleId}/send-to-maintenance", [])
        ->assertStatus(200)
        ->assertJsonPath('data.new_status', 'maintenance')
        ->assertJsonPath('data.route.pending_stops', 0);

    expect(VehicleModel::query()->whereKey($vehicleId)->value('status'))->toBe('maintenance');
});
