<?php

declare(strict_types=1);

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Infrastructure\Dispatch\OpsHealthAlertDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Unit del reactor de salud de operaciones: avisa al supervisor ante un estado no sano, de-dup por
 * check+día, fail-open. Sin base de datos: repos y bus falsos.
 */
const OHA_CHECK = 'outbox';
const OHA_DAY = '2026-12-18';
const OHA_SUPERVISOR = 'supervisor@dismac.test';

/** Excepción dedicada del doble de test (en vez de una genérica) para simular un fallo del repositorio. */
final class OhaRepositoryFailure extends RuntimeException {}

function ohaFakeBus(): CommandBus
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

function ohaFakeRepo(bool $exists, bool $throws = false): NotificationRepository
{
    return new class($exists, $throws) implements NotificationRepository
    {
        public function __construct(private bool $exists, private bool $throws) {}

        public function nextIdentity(): NotificationId
        {
            throw new OhaRepositoryFailure('no usado en el reactor');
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
                throw new OhaRepositoryFailure('fallo de lectura simulado');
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
function ohaMessage(string $event, array $payload): OutboxMessage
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

it('avisa al supervisor ante un check no sano', function (): void {
    $bus = ohaFakeBus();
    (new OpsHealthAlertDispatcher(ohaFakeRepo(false), $bus, OHA_SUPERVISOR, null))
        ->dispatch(ohaMessage('ops.health_alert', [
            'check' => OHA_CHECK,
            'status' => 'unhealthy',
            'detail' => 'dead-letter=3 supera el umbral 0.',
            'detected_at' => OHA_DAY.'T10:00:00+00:00',
        ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(QueueNotification::class)
        ->and($bus->dispatched[0]->messageType)->toBe(MessageType::SupervisorIncident->value)
        ->and($bus->dispatched[0]->shipmentId)->toBe('ops-health:'.OHA_CHECK.':'.OHA_DAY);
});

it('de-dup por check+día', function (): void {
    $bus = ohaFakeBus();
    (new OpsHealthAlertDispatcher(ohaFakeRepo(true), $bus, OHA_SUPERVISOR, null))
        ->dispatch(ohaMessage('ops.health_alert', [
            'check' => OHA_CHECK, 'status' => 'unhealthy', 'detail' => 'x', 'detected_at' => OHA_DAY.'T11:00:00+00:00',
        ]));

    expect($bus->dispatched)->toBeEmpty();
});

it('es fail-open ante error de lectura', function (): void {
    $bus = ohaFakeBus();
    (new OpsHealthAlertDispatcher(ohaFakeRepo(false, true), $bus, OHA_SUPERVISOR, null))
        ->dispatch(ohaMessage('ops.health_alert', [
            'check' => OHA_CHECK, 'status' => 'unhealthy', 'detail' => 'x', 'detected_at' => OHA_DAY.'T11:00:00+00:00',
        ]));

    expect($bus->dispatched)->toBeEmpty();
});

it('ignora otro evento o sin check', function (): void {
    $bus = ohaFakeBus();
    $reactor = new OpsHealthAlertDispatcher(ohaFakeRepo(false), $bus, OHA_SUPERVISOR, null);

    $reactor->dispatch(ohaMessage('ops.health_alert', ['check' => '', 'status' => 'unhealthy', 'detail' => 'x', 'detected_at' => OHA_DAY]));
    $reactor->dispatch(ohaMessage('outbox.something_else', ['check' => OHA_CHECK]));

    expect($bus->dispatched)->toBeEmpty();
});
