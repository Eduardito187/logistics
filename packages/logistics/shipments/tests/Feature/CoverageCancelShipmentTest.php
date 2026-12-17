<?php

declare(strict_types=1);

use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\CancelShipment\CancelShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\ValueObject\OrderSource;
use Logistics\Shipments\Domain\ValueObject\ShipmentId;
use Logistics\Shipments\Domain\ValueObject\ShipmentStatus;
use Logistics\Shipments\Domain\ValueObject\SourceReference;

/**
 * Cobertura del comando de anulación de envíos (ADR 020): el handler carga el agregado, aplica la
 * transición del dominio, persiste y publica eventos por el outbox dentro de la transacción del CommandBus.
 * Ejercita el happy-path (Received → Cancelled), la guarda no-op en estado terminal y el envío inexistente.
 * Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    $this->bus = app(CommandBus::class);
    $this->shipments = app(ShipmentRepository::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Siembra un pedido recibido y devuelve su id interno. */
function seedShipmentToCancel(string $externalId): string
{
    app(CommandBus::class)->dispatch(new ReceiveShipment(
        source: 'STORE',
        externalId: $externalId,
        customerName: 'Cliente a anular',
        addressText: 'Av. 6 de Agosto 2170, La Paz',
        addressReference: null,
        lat: -16.5,
        lng: -68.15,
        lines: [new ShipmentLineInput('SKU-CANCEL-1', 'Cocina', 1)],
    ));

    $shipment = app(ShipmentRepository::class)->findBySourceReference(
        SourceReference::of(OrderSource::Store, $externalId),
    );

    return $shipment?->id()->toString() ?? throw new RuntimeException("envío no encontrado: {$externalId}");
}

it('anula un envío recibido dejándolo en estado Cancelled', function (): void {
    $id = seedShipmentToCancel('CANCEL-'.uniqid());

    $this->bus->dispatch(new CancelShipment($id, 'order_cancelled'));

    $reloaded = $this->shipments->findById(ShipmentId::fromString($id));
    expect($reloaded)->not->toBeNull()
        ->and($reloaded->status())->toBe(ShipmentStatus::Cancelled);
});

it('es no-op sobre un envío ya anulado (reentrega at-least-once del outbox)', function (): void {
    $id = seedShipmentToCancel('CANCEL-NOOP-'.uniqid());

    $this->bus->dispatch(new CancelShipment($id));
    // Segunda anulación: el estado terminal no se vuelve a tocar y no lanza.
    $this->bus->dispatch(new CancelShipment($id, 'otra vez'));

    expect($this->shipments->findById(ShipmentId::fromString($id))->status())
        ->toBe(ShipmentStatus::Cancelled);
});

it('lanza una excepción de dominio al anular un envío inexistente', function (): void {
    $this->bus->dispatch(new CancelShipment('01920000-0000-7000-8000-000000000000'));
})->throws(ShipmentsException::class);
