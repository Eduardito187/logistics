<?php

declare(strict_types=1);

use Logistics\Execution\Application\Command\MarkShipmentDeparted\MarkShipmentDeparted;
use Logistics\Execution\Application\Command\MarkShipmentDeparted\MarkShipmentDepartedHandler;
use Logistics\Execution\Application\Contract\OrderLabelsGate;
use Logistics\Execution\Domain\Contract\DeliveryRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\Delivery;
use Logistics\Execution\Domain\ValueObject\DeliveryId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\ValueObject\FulfillmentMode;

/**
 * Guarda de etiquetas en la SALIDA: el bloqueo duro es OPCIONAL (default apagado). Con el bloqueo activo y sin
 * etiquetas se rechaza la salida; apagado (el caso normal) la salida procede igual (el aviso al supervisor lo
 * manda el reactor del outbox). Test unitario puro (sin DB).
 */
const MSD_SHIPMENT = 'a1111111-1111-7111-8111-111111111111';

function msdDelivery(): Delivery
{
    return Delivery::open(
        DeliveryId::generate(),
        MSD_SHIPMENT,
        'b2222222-2222-7222-8222-222222222222',
        FulfillmentMode::Owned,
        new DateTimeImmutable,
    );
}

function msdRepo(?Delivery $delivery): DeliveryRepository
{
    return new class($delivery) implements DeliveryRepository
    {
        public ?Delivery $saved = null;

        public function __construct(private ?Delivery $delivery) {}

        public function nextIdentity(): DeliveryId
        {
            return DeliveryId::generate();
        }

        public function save(Delivery $delivery): void
        {
            $this->saved = $delivery;
        }

        public function findById(DeliveryId $id): ?Delivery
        {
            return $this->delivery;
        }

        public function findByShipmentId(string $shipmentId): ?Delivery
        {
            return $this->delivery;
        }

        public function findByVehicleId(string $vehicleId, ?int $limit = null, int $offset = 0, array $statuses = []): array
        {
            return [];
        }

        public function countByVehicleId(string $vehicleId, array $statuses = []): int
        {
            return 0;
        }
    };
}

function msdEvents(): RecordDomainEvents
{
    $store = new class implements OutboxStore
    {
        public function append(OutboxMessage $message): void
        {
            // stub: el test no necesita persistir mensajes del outbox
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void
        {
            // stub: el test no necesita persistir mensajes del outbox
        }
    };

    $clock = new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-11-20 12:00:00');
        }
    };

    return new RecordDomainEvents($store, $clock);
}

function msdGate(bool $hasLabels): OrderLabelsGate
{
    return new class($hasLabels) implements OrderLabelsGate
    {
        public function __construct(private bool $hasLabels) {}

        public function hasLabelsForShipment(string $shipmentId): bool
        {
            return $this->hasLabels;
        }
    };
}

function msdCommand(): MarkShipmentDeparted
{
    return new MarkShipmentDeparted(MSD_SHIPMENT, '2026-11-20T12:00:00+00:00');
}

it('bloquea la salida sin etiquetas cuando el bloqueo está activo', function (): void {
    $handler = new MarkShipmentDepartedHandler(msdRepo(msdDelivery()), msdEvents(), msdGate(false), true);

    expect(fn (): mixed => $handler->handle(msdCommand()))->toThrow(ExecutionException::class);
});

it('NO bloquea por default aunque falten etiquetas: la salida procede (el aviso va por el outbox)', function (): void {
    $repo = msdRepo(msdDelivery());
    $handler = new MarkShipmentDepartedHandler($repo, msdEvents(), msdGate(false), false);

    $handler->handle(msdCommand());

    expect($repo->saved)->not->toBeNull();
});

it('NO bloquea cuando el pedido sí tiene etiquetas, aun con el bloqueo activo', function (): void {
    $repo = msdRepo(msdDelivery());
    $handler = new MarkShipmentDepartedHandler($repo, msdEvents(), msdGate(true), true);

    $handler->handle(msdCommand());

    expect($repo->saved)->not->toBeNull();
});
