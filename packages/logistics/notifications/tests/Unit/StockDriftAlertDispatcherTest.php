<?php

declare(strict_types=1);

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Infrastructure\Dispatch\StockDriftAlertDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Unit del reactor de drift de stock: filtra por evento, avisa al supervisor una sola vez (de-dup por
 * nodo+día) y es fail-open ante error de lectura. Sin base de datos: repos y bus falsos.
 */
const SDA_NODE = 'node-sda-01';
const SDA_SUPERVISOR = 'supervisor@dismac.test';
const SDA_AT = '2026-12-18T10:00:00+00:00';

/** Excepción dedicada del doble de test (en vez de una genérica) para simular un fallo del repositorio. */
final class SdaRepositoryFailure extends RuntimeException {}

/**
 * Bus de comandos falso que solo acumula lo despachado.
 */
function sdaFakeBus(): CommandBus
{
    return new class implements CommandBus
    {
        /** @var list<Command> */
        public array $dispatched = [];

        public function dispatch(Command $command): void
        {
            $this->dispatched[] = $command;
        }
    };
}

/**
 * Repositorio de notificaciones falso: solo controla existsForShipmentAndType (true/false o excepción).
 */
function sdaFakeRepo(bool $exists, bool $throws = false): NotificationRepository
{
    return new class($exists, $throws) implements NotificationRepository
    {
        public function __construct(private bool $exists, private bool $throws) {}

        public function nextIdentity(): NotificationId
        {
            throw new SdaRepositoryFailure('no usado en el reactor');
        }

        public function save(Notification $notification): void
        {
            // No-op: este doble de test no persiste nada.
        }

        public function findById(NotificationId $id): ?Notification
        {
            return null;
        }

        public function existsForShipmentAndType(string $shipmentId, MessageType $messageType): bool
        {
            if ($this->throws) {
                throw new SdaRepositoryFailure('fallo de lectura simulado');
            }

            return $this->exists;
        }

        public function findByShipment(string $shipmentId): array
        {
            return [];
        }

        public function latest(int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function count(): int
        {
            return 0;
        }
    };
}

/**
 * @param array<string, mixed> $payload
 */
function sdaMessage(string $event, array $payload): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'test.aggregate',
        Uuid::generate()->value,
        $event,
        $payload,
        OutboxStatus::Pending,
        0,
        new DateTimeImmutable,
        new DateTimeImmutable,
        null,
        null,
    );
}

it('avisa al supervisor ante drift de stock (una vez)', function (): void {
    $bus = sdaFakeBus();
    (new StockDriftAlertDispatcher(sdaFakeRepo(false), $bus, SDA_SUPERVISOR, null))
        ->dispatch(sdaMessage('inventory.stock_drift_detected', [
            'node_id' => SDA_NODE,
            'discrepancies' => 3,
            'checked_skus' => 42,
            'detected_at' => SDA_AT,
        ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(QueueNotification::class)
        ->and($bus->dispatched[0]->messageType)->toBe(MessageType::SupervisorIncident->value)
        ->and($bus->dispatched[0]->shipmentId)->toBe('stock-drift:'.SDA_NODE.':2026-12-18');
});

it('no avisa si ya existe el aviso del día (de-dup)', function (): void {
    $bus = sdaFakeBus();
    (new StockDriftAlertDispatcher(sdaFakeRepo(true), $bus, SDA_SUPERVISOR, null))
        ->dispatch(sdaMessage('inventory.stock_drift_detected', [
            'node_id' => SDA_NODE,
            'discrepancies' => 3,
            'checked_skus' => 42,
            'detected_at' => SDA_AT,
        ]));

    expect($bus->dispatched)->toBeEmpty();
});

it('es fail-open ante error de lectura', function (): void {
    $bus = sdaFakeBus();
    (new StockDriftAlertDispatcher(sdaFakeRepo(false, true), $bus, SDA_SUPERVISOR, null))
        ->dispatch(sdaMessage('inventory.stock_drift_detected', [
            'node_id' => SDA_NODE,
            'discrepancies' => 3,
            'checked_skus' => 42,
            'detected_at' => SDA_AT,
        ]));

    expect($bus->dispatched)->toBeEmpty();
});

it('no avisa sin discrepancias ni ante otro evento', function (): void {
    $bus = sdaFakeBus();
    $reactor = new StockDriftAlertDispatcher(sdaFakeRepo(false), $bus, SDA_SUPERVISOR, null);

    $reactor->dispatch(sdaMessage('inventory.stock_drift_detected', [
        'node_id' => SDA_NODE,
        'discrepancies' => 0,
        'checked_skus' => 42,
        'detected_at' => SDA_AT,
    ]));
    $reactor->dispatch(sdaMessage('warehouse.something_else', ['node_id' => SDA_NODE]));

    expect($bus->dispatched)->toBeEmpty();
});
