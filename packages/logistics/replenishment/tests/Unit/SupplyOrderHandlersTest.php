<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrder;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrder;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrder;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrderHandler;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransit;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransitHandler;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceived;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceivedHandler;
use Logistics\Replenishment\Application\Command\SetSupplyLines\SetSupplyLines;
use Logistics\Replenishment\Application\Command\SetSupplyLines\SetSupplyLinesHandler;
use Logistics\Replenishment\Application\Query\GetSupplyOrder\GetSupplyOrder;
use Logistics\Replenishment\Application\Query\GetSupplyOrder\GetSupplyOrderHandler;
use Logistics\Replenishment\Application\Query\ListSupplyOrders\ListSupplyOrders;
use Logistics\Replenishment\Application\Query\ListSupplyOrders\ListSupplyOrdersHandler;
use Logistics\Replenishment\Application\ReadModel\SupplyOrderView;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Handlers de abastecimiento (SupplyOrder) sobre un repositorio en memoria y un outbox falso: camino feliz
 * (guarda + publica) y guardas (no existe / transición inválida). Estilo de los tests Unit de otros
 * contextos (p. ej. carriers): sin Laravel, sin base de datos.
 */
function supplyHandlersClock(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-14T12:00:00+00:00');
        }
    };
}

function supplyHandlersOutbox(): OutboxStore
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

function supplyHandlersRepo(): SupplyOrderRepository
{
    return new class implements SupplyOrderRepository
    {
        /** @var array<string, SupplyOrder> */
        public array $stored = [];

        public int $saves = 0;

        private int $seq = 0;

        public function nextIdentity(): SupplyOrderId
        {
            return SupplyOrderId::generate();
        }

        public function nextReference(): string
        {
            return 'REP-'.str_pad((string) (++$this->seq), 6, '0', STR_PAD_LEFT);
        }

        public function save(SupplyOrder $order): void
        {
            $this->stored[$order->id()->toString()] = $order;
            $this->saves++;
        }

        public function findById(SupplyOrderId $id): ?SupplyOrder
        {
            return $this->stored[$id->toString()] ?? null;
        }

        public function all(): array
        {
            return array_values($this->stored);
        }

        public function filter(?string $status, ?string $originNodeId, ?int $limit = null, ?int $offset = null): array
        {
            $filtered = $this->matching($status, $originNodeId);

            if ($offset !== null || $limit !== null) {
                $filtered = array_slice($filtered, $offset ?? 0, $limit);
            }

            return array_values($filtered);
        }

        public function countFilter(?string $status, ?string $originNodeId): int
        {
            return count($this->matching($status, $originNodeId));
        }

        /**
         * @return list<string>
         */
        public function openDraftSkusForDestinationOn(string $destinationNodeId, string $date): array
        {
            // Estos tests no ejercitan la idempotencia de la auto-reposición: sin borradores previos.
            return [];
        }

        /**
         * @return list<SupplyOrder>
         */
        private function matching(?string $status, ?string $originNodeId): array
        {
            return array_values(array_filter($this->stored, static function (SupplyOrder $order) use ($status, $originNodeId): bool {
                if ($status !== null && $status !== '' && $order->status()->value !== $status) {
                    return false;
                }

                return !($originNodeId !== null && $originNodeId !== '' && $order->originNodeId() !== $originNodeId);
            }));
        }
    };
}

/**
 * Crea una orden por el handler y devuelve su id (para encadenar transiciones).
 */
function createSupplyOrderVia(SupplyOrderRepository $repo, OutboxStore $outbox, string $origin = 'origin-node'): string
{
    (new CreateSupplyOrderHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock())))
        ->handle(new CreateSupplyOrder($origin, 'destination-node', [['sku' => 'DIS-1', 'quantity' => 10]]));

    /** @var array<string, SupplyOrder> $stored */
    $stored = $repo->stored;
    $ids = array_keys($stored);

    return (string) end($ids);
}

it('crea una orden de abastecimiento, la guarda y publica el evento', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();

    (new CreateSupplyOrderHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock())))
        ->handle(new CreateSupplyOrder('origin-node', 'destination-node', [['sku' => 'dis-1', 'quantity' => 10]]));

    expect($repo->saves)->toBe(1)
        ->and($repo->all())->toHaveCount(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('replenishment.supply_order_created')
        ->and($outbox->messages[0]->aggregateType())->toBe('replenishment.supply_order');
});

it('rechaza crear una orden sin líneas', function (): void {
    $repo = supplyHandlersRepo();
    $handler = new CreateSupplyOrderHandler($repo, new RecordDomainEvents(supplyHandlersOutbox(), supplyHandlersClock()));

    expect(fn () => $handler->handle(new CreateSupplyOrder('a', 'b', [])))
        ->toThrow(ReplenishmentException::class);
});

it('reemplaza las líneas de una orden en borrador', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $id = createSupplyOrderVia($repo, $outbox);

    (new SetSupplyLinesHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock())))
        ->handle(new SetSupplyLines($id, [['sku' => 'DIS-2', 'quantity' => 5]]));

    expect($repo->findById(SupplyOrderId::fromString($id))->lines())->toHaveCount(1)
        ->and($repo->findById(SupplyOrderId::fromString($id))->lines()[0]->sku)->toBe('DIS-2');
});

it('falla al editar líneas de una orden inexistente', function (): void {
    $repo = supplyHandlersRepo();
    $handler = new SetSupplyLinesHandler($repo, new RecordDomainEvents(supplyHandlersOutbox(), supplyHandlersClock()));

    expect(fn () => $handler->handle(new SetSupplyLines(SupplyOrderId::generate()->toString(), [['sku' => 'X', 'quantity' => 1]])))
        ->toThrow(ReplenishmentException::class, 'La orden de abastecimiento no existe.');
});

it('aprueba una orden y publica el evento PIN', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $id = createSupplyOrderVia($repo, $outbox);

    (new ApproveSupplyOrderHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock())))
        ->handle(new ApproveSupplyOrder($id));

    $approved = array_values(array_filter(
        $outbox->messages,
        static fn (OutboxMessage $m): bool => $m->eventName() === 'replenishment.supply_order_approved',
    ));
    expect($approved)->toHaveCount(1)
        ->and($approved[0]->payload())->toHaveKeys(['supply_order_id', 'origin_node_id', 'destination_node_id', 'lines']);
});

it('falla al aprobar una orden inexistente', function (): void {
    $repo = supplyHandlersRepo();
    $handler = new ApproveSupplyOrderHandler($repo, new RecordDomainEvents(supplyHandlersOutbox(), supplyHandlersClock()));

    expect(fn () => $handler->handle(new ApproveSupplyOrder(SupplyOrderId::generate()->toString())))
        ->toThrow(ReplenishmentException::class);
});

it('recorre en tránsito y recibido por los handlers', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $record = new RecordDomainEvents($outbox, supplyHandlersClock());
    $id = createSupplyOrderVia($repo, $outbox);

    (new ApproveSupplyOrderHandler($repo, $record))->handle(new ApproveSupplyOrder($id));
    (new MarkSupplyOrderInTransitHandler($repo, $record))->handle(new MarkSupplyOrderInTransit($id));
    (new MarkSupplyOrderReceivedHandler($repo, $record))->handle(new MarkSupplyOrderReceived($id));

    expect($repo->findById(SupplyOrderId::fromString($id))->status()->value)->toBe('received');
});

it('falla al poner en tránsito una orden no aprobada', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $id = createSupplyOrderVia($repo, $outbox);
    $handler = new MarkSupplyOrderInTransitHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock()));

    expect(fn () => $handler->handle(new MarkSupplyOrderInTransit($id)))
        ->toThrow(ReplenishmentException::class);
});

it('anula una orden por el handler con un motivo', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $id = createSupplyOrderVia($repo, $outbox);

    (new CancelSupplyOrderHandler($repo, new RecordDomainEvents($outbox, supplyHandlersClock())))
        ->handle(new CancelSupplyOrder($id, 'Sin stock'));

    expect($repo->findById(SupplyOrderId::fromString($id))->status()->value)->toBe('cancelled');
});

it('consulta una orden por id devolviendo su proyección o null', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $id = createSupplyOrderVia($repo, $outbox);
    $handler = new GetSupplyOrderHandler($repo);

    $view = $handler->handle(new GetSupplyOrder($id));
    expect($view)->toBeInstanceOf(SupplyOrderView::class)
        ->and($view->id)->toBe($id)
        ->and($handler->handle(new GetSupplyOrder(SupplyOrderId::generate()->toString())))->toBeNull();
});

it('lista las órdenes filtrando por estado y nodo de origen', function (): void {
    $repo = supplyHandlersRepo();
    $outbox = supplyHandlersOutbox();
    $record = new RecordDomainEvents($outbox, supplyHandlersClock());

    $draftId = createSupplyOrderVia($repo, $outbox, 'origin-A');
    $approvedId = createSupplyOrderVia($repo, $outbox, 'origin-B');
    (new ApproveSupplyOrderHandler($repo, $record))->handle(new ApproveSupplyOrder($approvedId));

    $handler = new ListSupplyOrdersHandler($repo);

    expect($handler->handle(new ListSupplyOrders(status: 'approved')))->toHaveCount(1)
        ->and($handler->handle(new ListSupplyOrders(originNodeId: 'origin-A')))->toHaveCount(1)
        ->and($handler->handle(new ListSupplyOrders))->toHaveCount(2);
});
