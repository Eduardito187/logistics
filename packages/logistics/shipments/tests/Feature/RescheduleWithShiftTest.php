<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Application\ReadModel\ShiftView;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/*
| Reprogramación por TURNO / PRESET (ADITIVO, OLA 0.3 / 2.3): con `shift_id` o `preset` la fecha y la ventana
| se derivan del lado del servidor contra el catálogo de turnos del municipio (fake acá). El comportamiento
| manual (ventana cruda) sigue intacto. Contra PostgreSQL (base logistics_test).
*/

beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);

    // Catálogo de turnos de ENTREGA del municipio (fake): mañana y tarde.
    app()->instance(ShiftCatalog::class, new class implements ShiftCatalog
    {
        public function findShift(string $municipalityId, string $scope, string $shiftId): ?ShiftView
        {
            return $shiftId === 'afternoon' ? new ShiftView('afternoon', 'Afternoon', '14:00', '18:00') : null;
        }

        public function shiftsFor(string $municipalityId, string $scope): array
        {
            return [
                new ShiftView('morning', 'Morning', '08:00', '12:00'),
                new ShiftView('afternoon', 'Afternoon', '14:00', '18:00'),
            ];
        }
    });
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Admin de la app, autenticado (el admin no tiene restricción de alcance para pedidos puntuales). */
function rwsAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::Admin);
    test()->actingAs($user, 'sanctum');

    return $user;
}

/** Fecha futura segura (no bloqueada en el calendario, que arranca vacío). */
function rwsFutureDate(): string
{
    return now()->addDays(3)->toDateString();
}

it('deriva la ventana del turno (shift_id) y reprograma el envío', function (): void {
    rwsAdmin();
    $shipment = ShipmentRecord::factory()->create();

    $response = test()->postJson('/api/v1/app/shipments/reschedule', [
        'scope' => ['shipment_ids' => [$shipment->id]],
        'new_date' => rwsFutureDate(),
        'municipality_id' => Uuid::generate()->value,
        'shift_id' => 'afternoon',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.applied', true)
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.shift_id', 'afternoon')
        ->assertJsonPath('data.window_start', '14:00')
        ->assertJsonPath('data.window_end', '18:00');

    $shipment->refresh();
    expect($shipment->delivery_window_start)->toBe('14:00')
        ->and($shipment->delivery_window_end)->toBe('18:00');
});

it('resuelve el preset "siguiente turno" a un turno configurado del municipio', function (): void {
    rwsAdmin();
    $shipment = ShipmentRecord::factory()->create();

    $response = test()->postJson('/api/v1/app/shipments/reschedule', [
        'scope' => ['shipment_ids' => [$shipment->id]],
        'municipality_id' => Uuid::generate()->value,
        'preset' => 'next_shift',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.applied', true)
        ->assertJsonPath('data.preset', 'next_shift')
        ->assertJsonPath('data.count', 1);

    // El "ahora" lo pone el servidor; la ventana resuelta es SIEMPRE uno de los turnos del municipio.
    expect($response->json('data.window_start'))->toBeIn(['08:00', '14:00']);
});

it('rechaza un shift_id que no existe para el municipio (422 shift_not_found)', function (): void {
    rwsAdmin();
    $shipment = ShipmentRecord::factory()->create();

    test()->postJson('/api/v1/app/shipments/reschedule', [
        'scope' => ['shipment_ids' => [$shipment->id]],
        'new_date' => rwsFutureDate(),
        'municipality_id' => Uuid::generate()->value,
        'shift_id' => 'graveyard',
    ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'shift_not_found');
});

it('sigue aceptando la ventana manual cruda (comportamiento de siempre, sin turnos)', function (): void {
    rwsAdmin();
    $shipment = ShipmentRecord::factory()->create();

    test()->postJson('/api/v1/app/shipments/reschedule', [
        'scope' => ['shipment_ids' => [$shipment->id]],
        'new_date' => rwsFutureDate(),
        'window_start' => '09:00',
        'window_end' => '11:00',
    ])
        ->assertOk()
        ->assertJsonPath('data.applied', true)
        ->assertJsonPath('data.window_start', '09:00')
        ->assertJsonPath('data.shift_id', null);
});
