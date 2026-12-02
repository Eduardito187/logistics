<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Application\Contract\BusinessAccountReader;
use Logistics\Shipments\Application\ReadModel\BusinessAccountView;

/**
 * OLA 4.2 — modalidad de transporte por pedido/envío: herencia del default de la cuenta B2B, sobreescritura
 * por pedido y cierre por «el cliente manda su camión» con prueba del cliente. Contra PostgreSQL
 * (base logistics_test).
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Liga un lector de cuentas B2B de prueba que devuelve el default de transporte dado para ESE id. */
function cpkFakeAccount(string $accountId, ?string $defaultTransportMode): void
{
    app()->bind(BusinessAccountReader::class, fn (): BusinessAccountReader => new class($accountId, $defaultTransportMode) implements BusinessAccountReader
    {
        public function __construct(private string $accountId, private ?string $mode) {}

        public function find(string $accountId): ?BusinessAccountView
        {
            if ($accountId !== $this->accountId) {
                return null;
            }

            return new BusinessAccountView($this->accountId, true, 'wholesale', 'net_30', $this->mode);
        }
    });
}

/** Ingresa un envío por el comando de dominio y devuelve su id. */
function cpkReceive(string $externalId, ?string $businessAccountId = null, ?string $transportMode = null): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'sap',
        externalId: $externalId,
        customerName: 'Ferretería Andina SRL',
        addressText: 'Parque Industrial PI-7, Santa Cruz',
        lines: [new ShipmentLineInput('LG-GT32', 'Heladera LG', 2)],
        businessAccountId: $businessAccountId,
        transportMode: $transportMode,
    ));

    return (string) DB::table('shipments')->where('external_id', $externalId)->value('id');
}

it('inherits the default transport mode from the B2B account when the order does not override it', function (): void {
    $accountId = '11111111-1111-7111-8111-111111111111';
    cpkFakeAccount($accountId, 'customer_pickup_own_vehicle');

    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8)), businessAccountId: $accountId);

    $row = DB::table('shipments')->where('id', $id)->first();
    expect($row->transport_mode)->toBe('customer_pickup_own_vehicle')
        ->and($row->business_account_id)->toBe($accountId);
});

it('lets the order override the inherited default transport mode', function (): void {
    $accountId = '22222222-2222-7222-8222-222222222222';
    cpkFakeAccount($accountId, 'customer_pickup_own_vehicle');

    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8)), businessAccountId: $accountId, transportMode: 'third_party');

    expect(DB::table('shipments')->where('id', $id)->value('transport_mode'))->toBe('third_party');
});

it('falls back to own fleet for a B2C order (no account)', function (): void {
    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8)));

    $row = DB::table('shipments')->where('id', $id)->first();
    expect($row->transport_mode)->toBe('own_fleet')
        ->and($row->business_account_id)->toBeNull();
});

it('closes the shipment by customer pickup with the customer evidence and emits the fact to the outbox', function (): void {
    $accountId = '33333333-3333-7333-8333-333333333333';
    cpkFakeAccount($accountId, 'customer_pickup_own_vehicle');
    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8)), businessAccountId: $accountId);

    $user = User::factory()->create();
    $user->assignRole(Role::Admin);
    $this->actingAs($user, 'sanctum');

    $this->postJson('/api/v1/app/shipments/'.$id.'/customer-pickup', [
        'proof_kind' => 'signature',
        'proof_reference' => 'evidence/pickup/andina.jpg',
        'captured_by' => 'Juan Mamani (CI 1023456 SC)',
        'occurred_at' => '2026-12-01T10:30:00-04:00',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'DELIVERED')
        ->assertJsonPath('data.shipment_id', $id);

    expect(DB::table('shipments')->where('id', $id)->value('status'))->toBe('DELIVERED');

    $event = DB::table('outbox_messages')
        ->where('aggregate_id', $id)
        ->where('event_name', 'shipments.shipment_picked_up_by_customer')
        ->first();
    expect($event)->not->toBeNull();

    $payload = json_decode((string) $event->payload, true);
    expect($payload['evidence_kind'])->toBe('signature')
        ->and($payload['captured_by'])->toBe('Juan Mamani (CI 1023456 SC)')
        ->and($payload['picked_up_at'])->toBe('2026-12-01T10:30:00-04:00');
});

it('rejects the customer-pickup close on a shipment that is not in that transport mode', function (): void {
    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8))); // own_fleet

    $user = User::factory()->create();
    $user->assignRole(Role::Admin);
    $this->actingAs($user, 'sanctum');

    $this->postJson('/api/v1/app/shipments/'.$id.'/customer-pickup', [
        'proof_kind' => 'photo',
        'proof_reference' => 'evidence/x.jpg',
        'captured_by' => 'Alguien',
    ])->assertStatus(409)->assertJsonPath('code', 'conflict');
});

it('denies the customer-pickup close to a role that is not loading/office staff', function (): void {
    $accountId = '44444444-4444-7444-8444-444444444444';
    cpkFakeAccount($accountId, 'customer_pickup_own_vehicle');
    $id = cpkReceive('CPK-'.strtoupper(substr(md5(uniqid()), 0, 8)), businessAccountId: $accountId);

    // Preparador sin ciudad: pasa el alcance (`order.scope`) pero NO está en los roles habilitados → 403.
    $user = User::factory()->create();
    $user->assignRole(Role::Preparador);
    $this->actingAs($user, 'sanctum');

    $this->postJson('/api/v1/app/shipments/'.$id.'/customer-pickup', [
        'proof_kind' => 'photo',
        'proof_reference' => 'evidence/x.jpg',
        'captured_by' => 'Juan',
    ])->assertStatus(403);
});
