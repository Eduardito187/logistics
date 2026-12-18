<?php

declare(strict_types=1);

use Logistics\Notifications\Application\Command\QueueNotification\QueueNotification;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Infrastructure\Dispatch\ReorderRunCompletedAlertDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Unit del reactor de cierre de corrida de reposición: avisa a compras solo si hubo sugerencias, de-dup por
 * nodo+fecha de corrida, fail-open. Sin base de datos: repos y bus falsos.
 */
const RRA_NODE = 'node-rra-01';
const RRA_DATE = '2026-12-18';
const RRA_BUYER = 'buyer@dismac.test';

/** Excepción dedicada del doble de test (en vez de una genérica) para simular un fallo del repositorio. */
final class RraRepositoryFailure extends RuntimeException {}

function rraFakeBus(): CommandBus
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

function rraFakeRepo(bool $exists, bool $throws = false): NotificationRepository
{
    return new class($exists, $throws) implements NotificationRepository
    {
        public function __construct(private bool $exists, private bool $throws) {}

        public function nextIdentity(): NotificationId
        {
            throw new RraRepositoryFailure('no usado en el reactor');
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
                throw new RraRepositoryFailure('fallo de lectura simulado');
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
function rraMessage(string $event, array $payload): OutboxMessage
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

it('avisa a compras cuando la corrida sugirió reponer', function (): void {
    $bus = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(false), $bus, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.reorder_run_completed', [
            'run_date' => RRA_DATE,
            'node_id' => RRA_NODE,
            'suggested_count' => 7,
            'below_threshold_skus' => 7,
        ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(QueueNotification::class)
        ->and($bus->dispatched[0]->messageType)->toBe(MessageType::SupervisorIncident->value)
        ->and($bus->dispatched[0]->shipmentId)->toBe('reorder-run:'.RRA_NODE.':'.RRA_DATE);
});

it('usa all cuando la corrida no trae nodo', function (): void {
    $bus = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(false), $bus, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.reorder_run_completed', [
            'run_date' => RRA_DATE,
            'node_id' => '',
            'suggested_count' => 2,
            'below_threshold_skus' => 2,
        ]));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0]->shipmentId)->toBe('reorder-run:all:'.RRA_DATE);
});

it('no avisa sin sugerencias', function (): void {
    $bus = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(false), $bus, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.reorder_run_completed', [
            'run_date' => RRA_DATE,
            'node_id' => RRA_NODE,
            'suggested_count' => 0,
            'below_threshold_skus' => 0,
        ]));

    expect($bus->dispatched)->toBeEmpty();
});

it('de-dup por nodo+fecha y fail-open ante error', function (): void {
    $dedup = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(true), $dedup, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.reorder_run_completed', [
            'run_date' => RRA_DATE, 'node_id' => RRA_NODE, 'suggested_count' => 7, 'below_threshold_skus' => 7,
        ]));

    $failOpen = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(false, true), $failOpen, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.reorder_run_completed', [
            'run_date' => RRA_DATE, 'node_id' => RRA_NODE, 'suggested_count' => 7, 'below_threshold_skus' => 7,
        ]));

    expect($dedup->dispatched)->toBeEmpty()
        ->and($failOpen->dispatched)->toBeEmpty();
});

it('ignora otro evento', function (): void {
    $bus = rraFakeBus();
    (new ReorderRunCompletedAlertDispatcher(rraFakeRepo(false), $bus, RRA_BUYER, null))
        ->dispatch(rraMessage('replenishment.supply_order_approved', ['node_id' => RRA_NODE]));

    expect($bus->dispatched)->toBeEmpty();
});
