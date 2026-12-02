<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * OLA 4.5 — saldo «x de n» (backorder): entregado vs pendiente por SKU/bulto, por pedido y por cuenta B2B,
 * derivado del estado por bulto (OLA 0.1). Ejemplo guía D3: 100 pedidas → 80 entregadas + 20 pendientes.
 * Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Admin autenticado (alcance sin restricción). */
function balAdmin(): void
{
    $user = User::factory()->create();
    $user->assignRole(Role::Admin);
    test()->actingAs($user, 'sanctum');
}

/**
 * Crea un envío con dos líneas y sus bultos; entrega `$deliveredA` bultos de la línea A.
 *
 * @return array{id: string, account: string}
 */
function balShipment(int $totalA, int $deliveredA, int $totalB, ?string $accountId = null): array
{
    $accountId ??= Uuid::generate()->value;
    $record = ShipmentRecord::factory()->create(['business_account_id' => $accountId]);
    $shipmentId = $record->id;

    $lineA = Uuid::generate()->value;
    $lineB = Uuid::generate()->value;
    DB::table('shipment_lines')->insert([
        ['id' => $lineA, 'shipment_id' => $shipmentId, 'sku' => 'HEL-100', 'product_name' => 'Heladera LG', 'quantity' => $totalA, 'created_at' => now(), 'updated_at' => now()],
        ['id' => $lineB, 'shipment_id' => $shipmentId, 'sku' => 'COC-200', 'product_name' => 'Cocina Mabe', 'quantity' => $totalB, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $deliveredUnitIds = [];
    $insertUnits = static function (string $lineId, int $total) use (&$deliveredUnitIds, $shipmentId): array {
        $ids = [];
        for ($i = 1; $i <= $total; $i++) {
            $unitId = Uuid::generate()->value;
            $ids[] = $unitId;
            DB::table('shipment_units')->insert([
                'id' => $unitId, 'shipment_id' => $shipmentId, 'line_id' => $lineId,
                'unit_index' => $i, 'unit_total' => $total, 'piece_index' => 1, 'piece_total' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    };

    $unitsA = $insertUnits($lineA, $totalA);
    $insertUnits($lineB, $totalB);

    $deliveredUnitIds = array_slice($unitsA, 0, $deliveredA);
    if ($deliveredUnitIds !== []) {
        DB::table('execution_deliveries')->insert([
            'id' => Uuid::generate()->value,
            'shipment_id' => $shipmentId,
            'status' => 'PARTIALLY_DELIVERED',
            'delivered_unit_ids' => json_encode(array_values($deliveredUnitIds)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return ['id' => $shipmentId, 'account' => $accountId];
}

it('reports the x-of-n balance per shipment, by SKU, from the per-unit delivered state', function (): void {
    ['id' => $id] = balShipment(totalA: 5, deliveredA: 3, totalB: 2);

    balAdmin();

    $response = $this->getJson('/api/v1/app/shipments/'.$id.'/balance')->assertOk();

    $response->assertJsonPath('data.total_units', 7)
        ->assertJsonPath('data.delivered_units', 3)
        ->assertJsonPath('data.pending_units', 4);

    $lines = collect($response->json('data.lines'))->keyBy('sku');
    expect($lines['HEL-100'])->toMatchArray(['sku' => 'HEL-100', 'product_name' => 'Heladera LG', 'total' => 5, 'delivered' => 3, 'pending' => 2])
        ->and($lines['COC-200'])->toMatchArray(['sku' => 'COC-200', 'product_name' => 'Cocina Mabe', 'total' => 2, 'delivered' => 0, 'pending' => 2]);
});

it('reports zero delivered when there is no delivery yet (all pending)', function (): void {
    ['id' => $id] = balShipment(totalA: 4, deliveredA: 0, totalB: 0);

    balAdmin();

    $this->getJson('/api/v1/app/shipments/'.$id.'/balance')
        ->assertOk()
        ->assertJsonPath('data.total_units', 4)
        ->assertJsonPath('data.delivered_units', 0)
        ->assertJsonPath('data.pending_units', 4);
});

it('consolidates the x-of-n balance per B2B account across its shipments', function (): void {
    $account = Uuid::generate()->value;
    balShipment(totalA: 5, deliveredA: 4, totalB: 0, accountId: $account); // 5 total, 4 delivered
    balShipment(totalA: 3, deliveredA: 1, totalB: 0, accountId: $account); // 3 total, 1 delivered

    balAdmin();

    $this->getJson('/api/v1/app/business-accounts/'.$account.'/balance')
        ->assertOk()
        ->assertJsonPath('data.business_account_id', $account)
        ->assertJsonPath('data.total_units', 8)
        ->assertJsonPath('data.delivered_units', 5)
        ->assertJsonPath('data.pending_units', 3)
        ->assertJsonPath('data.shipment_count', 2);
});

it('returns 404 for a shipment with no units', function (): void {
    balAdmin();

    $this->getJson('/api/v1/app/shipments/'.Uuid::generate()->value.'/balance')->assertStatus(404);
});
