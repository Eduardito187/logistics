<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Support\RoleCapabilities;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// Contrato de capacidades por rol que la app Flutter usa para armar el menú (server-driven UI): el endpoint
// /app/auth/me devuelve `capabilities` derivadas SIEMPRE del rol del token + banderas de feature, nunca del
// cliente. El foco es el set REDUCIDO del chofer.
beforeEach(function (): void {
    $this->withoutMiddleware(EnsureDeviceToken::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * @param array<string, mixed> $attributes
 */
function rcUser(Role $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

it('el chofer devuelve su set base (entrega en curso + Ayuda, sin la firma apagada por defecto)', function (): void {
    Sanctum::actingAs(rcUser(Role::Chofer));

    $response = $this->getJson('/api/v1/app/auth/me')->assertOk();

    expect($response->json('capabilities'))->toBe([
        RoleCapabilities::ROUTE_VIEW,
        RoleCapabilities::DELIVERY_POD,
        RoleCapabilities::DELIVERY_HANDOFF,
        RoleCapabilities::DELIVERY_FAIL,
        RoleCapabilities::ODOMETER_RECORD,
        RoleCapabilities::DELIVERY_SKIP,
        RoleCapabilities::ISSUE_REPORT,
        RoleCapabilities::VEHICLE_INCIDENT,
    ]);
});

it('la antigua bandera de firma en el POD ya no agrega capacidades (se retiró)', function (): void {
    config()->set('app_client.feature_flags', ['pod_signature' => true]);
    Sanctum::actingAs(rcUser(Role::Chofer));

    // Con la firma retirada, el chofer mantiene su set base aunque la bandera `pod_signature` venga en true.
    $this->getJson('/api/v1/app/auth/me')
        ->assertOk()
        ->assertJsonPath('capabilities', [
            RoleCapabilities::ROUTE_VIEW,
            RoleCapabilities::DELIVERY_POD,
            RoleCapabilities::DELIVERY_HANDOFF,
            RoleCapabilities::DELIVERY_FAIL,
            RoleCapabilities::ODOMETER_RECORD,
            RoleCapabilities::DELIVERY_SKIP,
            RoleCapabilities::ISSUE_REPORT,
            RoleCapabilities::VEHICLE_INCIDENT,
        ]);
});

it('cada rol operativo devuelve su set de capacidades', function (Role $role, array $expected): void {
    Sanctum::actingAs(rcUser($role));

    $this->getJson('/api/v1/app/auth/me')
        ->assertOk()
        ->assertJsonPath('capabilities', $expected);
})->with([
    'preparador' => [Role::Preparador, [
        RoleCapabilities::WORKLIST_VIEW,
        RoleCapabilities::PICKING_SCAN,
        RoleCapabilities::LABELS_PRINT,
        RoleCapabilities::LOADING_SCAN,
        RoleCapabilities::NODE_RECEIVE,
    ]],
    'tienda' => [Role::Tienda, [
        RoleCapabilities::PICKUP_COUNTER,
        RoleCapabilities::TRANSFER_RECEIVE,
        RoleCapabilities::RETURNS_MANAGE,
    ]],
    'transportista' => [Role::Transportista, [
        RoleCapabilities::ASSIGNMENTS_VIEW,
        RoleCapabilities::TRIP_START,
        RoleCapabilities::TRIP_CLOSE,
        RoleCapabilities::RATES_VIEW,
    ]],
    'supervisor' => [Role::Supervisor, [
        RoleCapabilities::ROUTE_VIEW,
        RoleCapabilities::DELIVERY_CLOSE_SHORT,
        RoleCapabilities::DELIVERY_FAIL_RESOLVE,
        RoleCapabilities::DELIVERY_RESCHEDULE,
        RoleCapabilities::SETTLEMENTS_MANAGE,
    ]],
    'planificador' => [Role::Planificador, [
        RoleCapabilities::PLAN_VIEW,
        RoleCapabilities::PLAN_PUBLISH,
        RoleCapabilities::TRIP_ASSISTANT,
    ]],
    'tripulante' => [Role::Tripulante, [
        RoleCapabilities::CREW_VIEW,
        RoleCapabilities::VEHICLE_VIEW,
    ]],
]);

it('el administrador recibe el catálogo completo de capacidades', function (): void {
    Sanctum::actingAs(rcUser(Role::Admin));

    $this->getJson('/api/v1/app/auth/me')
        ->assertOk()
        ->assertJsonPath('capabilities', RoleCapabilities::all());
});

it('el tripulante es solo lectura: nada de operar', function (): void {
    Sanctum::actingAs(rcUser(Role::Tripulante));

    $capabilities = $this->getJson('/api/v1/app/auth/me')->assertOk()->json('capabilities');

    expect($capabilities)->toBe([RoleCapabilities::CREW_VIEW, RoleCapabilities::VEHICLE_VIEW])
        ->and($capabilities)->not->toContain(RoleCapabilities::DELIVERY_POD)
        ->and($capabilities)->not->toContain(RoleCapabilities::PLAN_PUBLISH);
});

it('un usuario con varios roles recibe la unión de sus capacidades sin duplicados', function (): void {
    $user = rcUser(Role::Chofer);
    $user->assignRole(Role::Tripulante);
    Sanctum::actingAs($user);

    $capabilities = $this->getJson('/api/v1/app/auth/me')->assertOk()->json('capabilities');

    expect($capabilities)->toBe([
        RoleCapabilities::ROUTE_VIEW,
        RoleCapabilities::DELIVERY_POD,
        RoleCapabilities::DELIVERY_HANDOFF,
        RoleCapabilities::DELIVERY_FAIL,
        RoleCapabilities::ODOMETER_RECORD,
        RoleCapabilities::DELIVERY_SKIP,
        RoleCapabilities::ISSUE_REPORT,
        RoleCapabilities::VEHICLE_INCIDENT,
        RoleCapabilities::CREW_VIEW,
        RoleCapabilities::VEHICLE_VIEW,
    ])
        ->and($capabilities)->toBe(array_values(array_unique($capabilities)));
});

it('las capacidades salen del rol del token y NO de lo que mande el cliente', function (): void {
    Sanctum::actingAs(rcUser(Role::Chofer));

    // Aunque el cliente intente inyectar capacidades de admin en el request, el servidor las ignora: el set
    // se deriva del rol del token.
    $capabilities = $this->getJson('/api/v1/app/auth/me', [
        'X-Capabilities' => 'staff.manage',
    ])->assertOk()->json('capabilities');

    expect($capabilities)->toBe([
        RoleCapabilities::ROUTE_VIEW,
        RoleCapabilities::DELIVERY_POD,
        RoleCapabilities::DELIVERY_HANDOFF,
        RoleCapabilities::DELIVERY_FAIL,
        RoleCapabilities::ODOMETER_RECORD,
        RoleCapabilities::DELIVERY_SKIP,
        RoleCapabilities::ISSUE_REPORT,
        RoleCapabilities::VEHICLE_INCIDENT,
    ])
        ->and($capabilities)->not->toContain(RoleCapabilities::STAFF_MANAGE);
});

it('una cuenta sin rol válido recibe capacidades vacías', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/app/auth/me')
        ->assertOk()
        ->assertJsonPath('capabilities', []);
});
