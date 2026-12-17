<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Carriers\Application\Command\RecordCarrierCodCollected\RecordCarrierCodCollected;
use Logistics\Carriers\Application\Command\SetCarrierServiceShift\SetCarrierServiceShift;
use Logistics\Carriers\Application\Contract\CarrierServiceShifts;
use Logistics\Carriers\Domain\ValueObject\CarrierId;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Factory\CarrierFactory;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Exception\DomainException;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de dos command handlers del contexto carriers que no tienen puerta HTTP y se despachan
 * internamente: configurar el turno de servicio de un transportista (read-model, sin eventos) y registrar
 * el COD cobrado contra la liquidación del período (abre una pendiente del sistema si no hay abierta, e
 * idempotente por `deliveryId`). Se despachan por el CommandBus real (repos + outbox).
 *
 * Corre contra logistics_test (RefreshDatabase); se marca skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.');
    }
    $this->commands = app(CommandBus::class);
});

it('configura el turno de servicio de un transportista existente', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Flota Turnos']);

    $this->commands->dispatch(new SetCarrierServiceShift(
        carrierId: $carrier->id,
        municipality: 'La Paz',
        shiftId: 'turno-maniana',
    ));

    expect(app(CarrierServiceShifts::class)->shiftIdsFor($carrier->id, 'La Paz'))->toBe(['turno-maniana']);
});

it('rechaza configurar el turno de un transportista inexistente', function (): void {
    $this->commands->dispatch(new SetCarrierServiceShift(
        carrierId: CarrierId::generate()->toString(),
        municipality: 'La Paz',
        shiftId: 'turno-maniana',
    ));
})->throws(DomainException::class);

it('rechaza configurar el turno con municipio o turno vacío', function (): void {
    $carrier = CarrierFactory::new()->create(['name' => 'Flota Sin Municipio']);

    $this->commands->dispatch(new SetCarrierServiceShift(
        carrierId: $carrier->id,
        municipality: '   ',
        shiftId: 'turno-maniana',
    ));
})->throws(DomainException::class);

it('registra el COD cobrado abriendo una liquidación pendiente del sistema', function (): void {
    $carrierId = CarrierId::generate()->toString();
    $deliveryId = Uuid::generate()->value;

    $this->commands->dispatch(new RecordCarrierCodCollected(
        carrierId: $carrierId,
        period: '2026-03',
        deliveryId: $deliveryId,
        amountCents: 75000,
        currency: 'BOB',
        corridorFrom: 'CD-LPZ',
        corridorTo: 'store-centro',
    ));

    $row = DB::table('carrier_settlements')->where('carrier_id', $carrierId)->first();
    expect($row)->not->toBeNull()
        ->and((int) $row->cod_collected_cents)->toBe(75000);
});

it('es idempotente por entrega: no vuelve a sumar el mismo COD', function (): void {
    $carrierId = CarrierId::generate()->toString();
    $deliveryId = Uuid::generate()->value;

    $command = new RecordCarrierCodCollected(
        carrierId: $carrierId,
        period: '2026-04',
        deliveryId: $deliveryId,
        amountCents: 50000,
        currency: 'BOB',
    );

    $this->commands->dispatch($command);
    // Reentrega de la MISMA entrega: no-op idempotente (no suma dos veces).
    $this->commands->dispatch($command);

    $total = (int) DB::table('carrier_settlements')->where('carrier_id', $carrierId)->sum('cod_collected_cents');
    expect($total)->toBe(50000);
    expect(DB::table('carrier_settlements')->where('carrier_id', $carrierId)->count())->toBe(1);
});

it('acumula el COD de dos entregas distintas del mismo período', function (): void {
    $carrierId = CarrierId::generate()->toString();

    $this->commands->dispatch(new RecordCarrierCodCollected(
        carrierId: $carrierId,
        period: '2026-05',
        deliveryId: Uuid::generate()->value,
        amountCents: 30000,
        currency: 'BOB',
    ));
    $this->commands->dispatch(new RecordCarrierCodCollected(
        carrierId: $carrierId,
        period: '2026-05',
        deliveryId: Uuid::generate()->value,
        amountCents: 20000,
        currency: 'BOB',
    ));

    $total = (int) DB::table('carrier_settlements')->where('carrier_id', $carrierId)->sum('cod_collected_cents');
    expect($total)->toBe(50000);
});
