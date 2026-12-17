<?php

declare(strict_types=1);

use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\ValueObject\OrderSource;
use Logistics\Shipments\Domain\ValueObject\SourceReference;

/**
 * Cobertura de los controllers de oficina COD y nivel de servicio (Patrón F): se omite el middleware de
 * puerta/alcance para ejercitar el contrato del controller, su validación y la cadena CQRS. Recorre el
 * happy-path (2xx), la validación (422) y el error de dominio sobre un envío inexistente (409). Contra
 * PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Siembra un pedido recibido y devuelve su id interno. */
function seedShipmentForCod(string $externalId): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'STORE',
        externalId: $externalId,
        customerName: 'Cliente COD',
        addressText: 'Av. Montes 500, La Paz',
        addressReference: null,
        lat: -16.5,
        lng: -68.15,
        lines: [new ShipmentLineInput('SKU-COD-1', 'Televisor', 1)],
    ));

    $shipment = app(ShipmentRepository::class)->findBySourceReference(
        SourceReference::of(OrderSource::Store, $externalId),
    );

    return $shipment?->id()->toString() ?? throw new RuntimeException("envío no encontrado: {$externalId}");
}

it('fija el COD de un envío (200)', function (): void {
    $id = seedShipmentForCod('COD-'.uniqid());

    $this->putJson("/api/v1/app/shipments/{$id}/cod", [
        'cod_amount_cents' => 150000,
        'cod_currency' => 'BOB',
    ])->assertOk()
        ->assertJsonPath('data.shipment_id', $id)
        ->assertJsonPath('data.cod_amount_cents', 150000)
        ->assertJsonPath('data.cod_currency', 'BOB');
});

it('rechaza con 422 un COD sin el campo cod_amount_cents (regla present)', function (): void {
    $id = seedShipmentForCod('COD-422-'.uniqid());

    $this->putJson("/api/v1/app/shipments/{$id}/cod", [])
        ->assertStatus(422);
});

it('devuelve 409 al fijar COD sobre un envío inexistente', function (): void {
    $this->putJson('/api/v1/app/shipments/01920000-0000-7000-8000-000000000000/cod', [
        'cod_amount_cents' => 1000,
    ])->assertStatus(409);
});

it('cambia el nivel de servicio de un envío (200)', function (): void {
    $id = seedShipmentForCod('SL-'.uniqid());

    $this->putJson("/api/v1/app/shipments/{$id}/service-level", [
        'service_level' => 'express',
        'sla_minutes' => 120,
    ])->assertOk()
        ->assertJsonPath('data.shipment_id', $id)
        ->assertJsonPath('data.service_level', 'express')
        ->assertJsonPath('data.sla_minutes', 120);
});

it('rechaza con 422 un nivel de servicio fuera del catálogo', function (): void {
    $id = seedShipmentForCod('SL-422-'.uniqid());

    $this->putJson("/api/v1/app/shipments/{$id}/service-level", [
        'service_level' => 'turbo',
    ])->assertStatus(422);
});

it('devuelve 409 al cambiar el nivel de servicio de un envío inexistente', function (): void {
    $this->putJson('/api/v1/app/shipments/01920000-0000-7000-8000-000000000000/service-level', [
        'service_level' => 'standard',
    ])->assertStatus(409);
});
