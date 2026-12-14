<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrder;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrder;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrder;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrderHandler;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompleted;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompletedHandler;
use Logistics\Replenishment\Application\Command\SetPickups\SetPickups;
use Logistics\Replenishment\Application\Command\SetPickups\SetPickupsHandler;
use Logistics\Replenishment\Application\Query\GetCollectionOrder\GetCollectionOrder;
use Logistics\Replenishment\Application\Query\GetCollectionOrder\GetCollectionOrderHandler;
use Logistics\Replenishment\Application\Query\ListCollectionOrders\ListCollectionOrders;
use Logistics\Replenishment\Application\Query\ListCollectionOrders\ListCollectionOrdersHandler;
use Logistics\Replenishment\Application\ReadModel\CollectionOrderView;
use Logistics\Replenishment\Domain\Contract\CollectionOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Handlers de recojo multi-origen (CollectionOrder) sobre un repositorio en memoria y un outbox falso:
 * camino feliz (guarda + publica) y guardas (no existe / transición inválida).
 */
function collectionHandlersClock(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-14T12:00:00+00:00');
        }
    };
}

function collectionHandlersOutbox(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $messages = [];

        public function append(OutboxMessage $message): void
        {
            $this->messages[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };
}

function collectionHandlersRepo(): CollectionOrderRepository
{
    return new class implements CollectionOrderRepository
    {
        /** @var array<string, CollectionOrder> */
        public array $stored = [];

        public int $saves = 0;

        private int $seq = 0;

        public function nextIdentity(): CollectionOrderId
        {
            return CollectionOrderId::generate();
        }

        public function nextReference(): string
        {
            return 'COL-'.str_pad((string) (++$this->seq), 6, '0', STR_PAD_LEFT);
        }

        public function save(CollectionOrder $order): void
        {
            $this->stored[$order->id()->toString()] = $order;
            $this->saves++;
        }

        public function findById(CollectionOrderId $id): ?CollectionOrder
        {
            return $this->stored[$id->toString()] ?? null;
        }

        public function all(): array
        {
            return array_values($this->stored);
        }

        public function filter(?string $status, ?string $consolidationNodeId, ?int $limit = null, ?int $offset = null): array
        {
            $filtered = $this->matching($status, $consolidationNodeId);

            if ($offset !== null || $limit !== null) {
                $filtered = array_slice($filtered, $offset ?? 0, $limit);
            }

            return array_values($filtered);
        }

        public function countFilter(?string $status, ?string $consolidationNodeId): int
        {
            return count($this->matching($status, $consolidationNodeId));
        }

        /**
         * @return list<CollectionOrder>
         */
        private function matching(?string $status, ?string $consolidationNodeId): array
        {
            return array_values(array_filter($this->stored, static function (CollectionOrder $order) use ($status, $consolidationNodeId): bool {
                if ($status !== null && $status !== '' && $order->status()->value !== $status) {
                    return false;
                }

                return !($consolidationNodeId !== null && $consolidationNodeId !== '' && $order->consolidationNodeId() !== $consolidationNodeId);
            }));
        }
    };
}

/**
 * Crea una orden de recojo por el handler y devuelve su id.
 */
function createCollectionOrderVia(CollectionOrderRepository $repo, OutboxStore $outbox, string $hub = 'hub-node'): string
{
    (new CreateCollectionOrderHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock())))
        ->handle(new CreateCollectionOrder([['node_id' => 'node-a'], ['node_id' => 'node-b']], $hub));

    /** @var array<string, CollectionOrder> $stored */
    $stored = $repo->stored;
    $ids = array_keys($stored);

    return (string) end($ids);
}

it('crea una orden de recojo, la guarda y publica el evento', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();

    (new CreateCollectionOrderHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock())))
        ->handle(new CreateCollectionOrder([['node_id' => 'node-a'], ['node_id' => 'node-b']], 'hub-node'));

    expect($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('replenishment.collection_order_created')
        ->and($outbox->messages[0]->aggregateType())->toBe('replenishment.collection_order');
});

it('rechaza crear una orden de recojo sin puntos de origen', function (): void {
    $repo = collectionHandlersRepo();
    $handler = new CreateCollectionOrderHandler($repo, new RecordDomainEvents(collectionHandlersOutbox(), collectionHandlersClock()));

    expect(fn () => $handler->handle(new CreateCollectionOrder([], 'hub-node')))
        ->toThrow(ReplenishmentException::class);
});

it('reemplaza los puntos de una orden en borrador', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $id = createCollectionOrderVia($repo, $outbox);

    (new SetPickupsHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock())))
        ->handle(new SetPickups($id, [['node_id' => 'node-x']]));

    expect($repo->findById(CollectionOrderId::fromString($id))->pickups())->toHaveCount(1);
});

it('falla al editar puntos de una orden inexistente', function (): void {
    $repo = collectionHandlersRepo();
    $handler = new SetPickupsHandler($repo, new RecordDomainEvents(collectionHandlersOutbox(), collectionHandlersClock()));

    expect(fn () => $handler->handle(new SetPickups(CollectionOrderId::generate()->toString(), [['node_id' => 'n']])))
        ->toThrow(ReplenishmentException::class, 'La orden de recojo no existe.');
});

it('despacha una orden y publica el evento PIN', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $id = createCollectionOrderVia($repo, $outbox);

    (new DispatchCollectionOrderHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock())))
        ->handle(new DispatchCollectionOrder($id, 'vehicle-1', '2026-12-20'));

    $dispatched = array_values(array_filter(
        $outbox->messages,
        static fn (OutboxMessage $m): bool => $m->eventName() === 'replenishment.collection_order_dispatched',
    ));
    expect($dispatched)->toHaveCount(1)
        ->and($dispatched[0]->payload())->toHaveKeys(['collection_order_id', 'vehicle_id', 'date', 'pickups', 'consolidation_node_id', 'consolidation_geo'])
        ->and($dispatched[0]->payload()['consolidation_geo'])->toBeNull()
        ->and($repo->findById(CollectionOrderId::fromString($id))->status()->value)->toBe('dispatched');
});

it('falla al despachar una orden inexistente', function (): void {
    $repo = collectionHandlersRepo();
    $handler = new DispatchCollectionOrderHandler($repo, new RecordDomainEvents(collectionHandlersOutbox(), collectionHandlersClock()));

    expect(fn () => $handler->handle(new DispatchCollectionOrder(CollectionOrderId::generate()->toString(), 'vehicle-1', '2026-12-20')))
        ->toThrow(ReplenishmentException::class);
});

it('completa una orden despachada por el handler', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $record = new RecordDomainEvents($outbox, collectionHandlersClock());
    $id = createCollectionOrderVia($repo, $outbox);

    (new DispatchCollectionOrderHandler($repo, $record))->handle(new DispatchCollectionOrder($id, 'vehicle-1', '2026-12-20'));
    (new MarkCollectionOrderCompletedHandler($repo, $record))->handle(new MarkCollectionOrderCompleted($id));

    expect($repo->findById(CollectionOrderId::fromString($id))->status()->value)->toBe('completed');
});

it('falla al completar una orden no despachada', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $id = createCollectionOrderVia($repo, $outbox);
    $handler = new MarkCollectionOrderCompletedHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock()));

    expect(fn () => $handler->handle(new MarkCollectionOrderCompleted($id)))
        ->toThrow(ReplenishmentException::class);
});

it('anula una orden de recojo por el handler con un motivo', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $id = createCollectionOrderVia($repo, $outbox);

    (new CancelCollectionOrderHandler($repo, new RecordDomainEvents($outbox, collectionHandlersClock())))
        ->handle(new CancelCollectionOrder($id, 'Cliente canceló'));

    expect($repo->findById(CollectionOrderId::fromString($id))->status()->value)->toBe('cancelled');
});

it('consulta una orden de recojo por id devolviendo su proyección o null', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $id = createCollectionOrderVia($repo, $outbox);
    $handler = new GetCollectionOrderHandler($repo);

    $view = $handler->handle(new GetCollectionOrder($id));
    expect($view)->toBeInstanceOf(CollectionOrderView::class)
        ->and($view->id)->toBe($id)
        ->and($handler->handle(new GetCollectionOrder(CollectionOrderId::generate()->toString())))->toBeNull();
});

it('lista las órdenes de recojo filtrando por estado y nodo de consolidación', function (): void {
    $repo = collectionHandlersRepo();
    $outbox = collectionHandlersOutbox();
    $record = new RecordDomainEvents($outbox, collectionHandlersClock());

    createCollectionOrderVia($repo, $outbox, 'hub-A');
    $dispatchedId = createCollectionOrderVia($repo, $outbox, 'hub-B');
    (new DispatchCollectionOrderHandler($repo, $record))->handle(new DispatchCollectionOrder($dispatchedId, 'vehicle-1', '2026-12-20'));

    $handler = new ListCollectionOrdersHandler($repo);

    expect($handler->handle(new ListCollectionOrders(status: 'dispatched')))->toHaveCount(1)
        ->and($handler->handle(new ListCollectionOrders(consolidationNodeId: 'hub-A')))->toHaveCount(1)
        ->and($handler->handle(new ListCollectionOrders))->toHaveCount(2);
});
