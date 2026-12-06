<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Logistics\Execution\Application\Command\RecordLoadScan\RecordLoadScan;
use Logistics\Execution\Application\Command\RecordPreparationScan\RecordPreparationScan;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobro en destino (COD) junto al POD: el cuerpo trae `payment:{method,amount_cents,currency}`. La entrega
 * se cierra y el cobro queda persistido (columnas cod_*) y emitido como execution.payment_collected.
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);
    $this->actingAs(User::factory()->create(), 'sanctum');

    Storage::fake('pod');
    Storage::disk('pod')->put('pod/a.jpg', 'jpg');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

const CODF_AT = '2026-12-04T11:00:00-04:00';

/**
 * Prepara y carga un producto para dejar la entrega lista para el POD.
 */
function codfLoaded(string $shipment): void
{
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $vehicle = Uuid::generate()->value;

    $bus->dispatch(new RecordPreparationScan($shipment, $vehicle, 'U-1', -16.5, -68.15, 'dev', 'usr', '2026-12-04T08:00:00-04:00', 'codf-prep-'.$shipment));
    $bus->dispatch(new RecordLoadScan($shipment, 'U-1', -16.5, -68.15, 'dev', 'usr', '2026-12-04T08:30:00-04:00', 'codf-load-'.$shipment));
}

it('cierra la entrega con cobro en destino y persiste las columnas cod_*', function (): void {
    $shipment = Uuid::generate()->value;
    codfLoaded($shipment);

    test()->postJson('/api/v1/app/deliveries/proof-of-delivery', [
        'shipment_id' => $shipment,
        'unit_id' => 'U-1',
        'confirmation' => 'FIRMA_DIGITAL',
        'photo_path' => 'pod/a.jpg',
        'payment' => ['method' => 'cash', 'amount_cents' => 15000, 'currency' => 'BOB'],
        'occurred_at' => CODF_AT,
        'idempotency_key' => 'codf-1',
        'device_id' => 'dev',
        'user_id' => 'usr',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'DELIVERED');

    $row = DB::table('execution_deliveries')->where('shipment_id', $shipment)->first(['cod_method', 'cod_amount_cents', 'cod_currency']);
    expect($row?->cod_method)->toBe('cash')
        ->and((int) $row?->cod_amount_cents)->toBe(15000)
        ->and($row?->cod_currency)->toBe('BOB');

    // Hecho emitido al outbox para tesorería/transportistas.
    expect(DB::table('outbox_messages')->where('event_name', 'execution.payment_collected')->count())->toBeGreaterThan(0);
});

it('rechaza un cobro con monto no positivo (422)', function (): void {
    $shipment = Uuid::generate()->value;
    codfLoaded($shipment);

    test()->postJson('/api/v1/app/deliveries/proof-of-delivery', [
        'shipment_id' => $shipment,
        'unit_id' => 'U-1',
        'confirmation' => 'FIRMA_DIGITAL',
        'photo_path' => 'pod/a.jpg',
        'payment' => ['method' => 'cash', 'amount_cents' => 0],
        'occurred_at' => CODF_AT,
        'idempotency_key' => 'codf-2',
        'device_id' => 'dev',
        'user_id' => 'usr',
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});

it('el POD sin payment sigue cerrando la entrega sin cobro', function (): void {
    $shipment = Uuid::generate()->value;
    codfLoaded($shipment);

    test()->postJson('/api/v1/app/deliveries/proof-of-delivery', [
        'shipment_id' => $shipment,
        'unit_id' => 'U-1',
        'confirmation' => 'FIRMA_DIGITAL',
        'photo_path' => 'pod/a.jpg',
        'occurred_at' => CODF_AT,
        'idempotency_key' => 'codf-3',
        'device_id' => 'dev',
        'user_id' => 'usr',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'DELIVERED');

    $row = DB::table('execution_deliveries')->where('shipment_id', $shipment)->first(['cod_method']);
    expect($row?->cod_method)->toBeNull();
});
