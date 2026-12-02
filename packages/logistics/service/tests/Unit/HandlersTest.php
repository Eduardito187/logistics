<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Service\Application\Command\AssignTechnician\AssignTechnician;
use Logistics\Service\Application\Command\AssignTechnician\AssignTechnicianHandler;
use Logistics\Service\Application\Command\CancelServiceOrder\CancelServiceOrder;
use Logistics\Service\Application\Command\CancelServiceOrder\CancelServiceOrderHandler;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrder;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrderHandler;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSite;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSiteHandler;
use Logistics\Service\Application\Command\RescheduleServiceOrder\RescheduleServiceOrder;
use Logistics\Service\Application\Command\RescheduleServiceOrder\RescheduleServiceOrderHandler;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrder;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrderHandler;
use Logistics\Service\Application\Query\GetServiceOrder\GetServiceOrder;
use Logistics\Service\Application\Query\GetServiceOrder\GetServiceOrderHandler;
use Logistics\Service\Application\Query\ListServiceOrders\ListServiceOrders;
use Logistics\Service\Application\Query\ListServiceOrders\ListServiceOrdersHandler;
use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Shared\Application\ReadModel\Page;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Repositorio en memoria del contexto service para probar los handlers sin Laravel ni base. Guarda el
 * agregado directamente (no persiste a filas); el código es un correlativo de prueba único.
 */
function serviceInMemoryRepo(): ServiceOrderRepository
{
    return new class implements ServiceOrderRepository
    {
        /** @var array<string, ServiceOrder> */
        public array $orders = [];

        private int $seq = 0;

        public function nextIdentity(): ServiceOrderId
        {
            return ServiceOrderId::generate();
        }

        public function nextCode(): string
        {
            $this->seq++;

            return sprintf('SVC-TEST-%04d', $this->seq);
        }

        public function save(ServiceOrder $order): void
        {
            $this->orders[$order->id()->toString()] = $order;
        }

        public function findById(ServiceOrderId $id): ?ServiceOrder
        {
            return $this->orders[$id->toString()] ?? null;
        }

        public function listBy(?string $technicianId = null, ?string $scheduledDate = null, ?string $status = null, ?int $limit = null, ?int $offset = null): array
        {
            $matches = array_values(array_filter($this->orders, static function (ServiceOrder $order) use ($technicianId, $status): bool {
                if ($technicianId !== null && $order->technicianId() !== $technicianId) {
                    return false;
                }

                return $status === null || $order->status()->value === $status;
            }));

            return array_values($matches);
        }

        public function countBy(?string $technicianId = null, ?string $scheduledDate = null, ?string $status = null): int
        {
            return count($this->listBy($technicianId, $scheduledDate, $status));
        }
    };
}

/**
 * RecordDomainEvents con un outbox en memoria y reloj fijo (no toca base).
 */
function serviceRecordEvents(): RecordDomainEvents
{
    $store = new class implements OutboxStore
    {
        public function append(OutboxMessage $message): void {}

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };

    $clock = new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-01 09:00:00');
        }
    };

    return new RecordDomainEvents($store, $clock);
}

it('crea una orden de servicio por el handler', function (): void {
    $repo = serviceInMemoryRepo();
    (new CreateServiceOrderHandler($repo, serviceRecordEvents()))->handle(new CreateServiceOrder(
        type: 'install',
        customerName: 'Ana',
        address: 'Calle 1',
        scheduledDate: '2026-12-10',
        window: 'morning',
        originKind: 'order',
        originReference: 'ORD-9',
        technicianId: '42',
    ));

    expect($repo->orders)->toHaveCount(1);
    $order = array_values($repo->orders)[0];
    expect($order->status())->toBe(ServiceStatus::Scheduled)
        ->and($order->technicianId())->toBe('42')
        ->and($order->origin()?->reference)->toBe('ORD-9');
});

it('recorre el ciclo asignar → en sitio → resolver por handlers', function (): void {
    $repo = serviceInMemoryRepo();
    $events = serviceRecordEvents();
    (new CreateServiceOrderHandler($repo, $events))->handle(new CreateServiceOrder(
        type: 'repair',
        customerName: 'Carlos',
        address: 'Calle 2',
        scheduledDate: '2026-12-10',
        window: 'morning',
    ));
    $id = array_keys($repo->orders)[0];

    (new AssignTechnicianHandler($repo, $events))->handle(new AssignTechnician($id, '7'));
    (new MarkServiceOnSiteHandler($repo, $events))->handle(new MarkServiceOnSite($id));
    (new ResolveServiceOrderHandler($repo, $events))->handle(new ResolveServiceOrder(
        serviceOrderId: $id,
        photoUrls: ['https://cdn.test/a.jpg'],
        checklist: [['label' => 'Works', 'passed' => true, 'note' => null]],
    ));

    expect($repo->orders[$id]->status())->toBe(ServiceStatus::Resolved)
        ->and($repo->orders[$id]->evidence()?->photoUrls)->toBe(['https://cdn.test/a.jpg']);
});

it('reprograma y cancela por handlers', function (): void {
    $repo = serviceInMemoryRepo();
    $events = serviceRecordEvents();
    (new CreateServiceOrderHandler($repo, $events))->handle(new CreateServiceOrder(
        type: 'deliver',
        customerName: 'Lucia',
        address: 'Calle 3',
        scheduledDate: '2026-12-10',
        window: 'morning',
    ));
    $id = array_keys($repo->orders)[0];

    (new RescheduleServiceOrderHandler($repo, $events))->handle(new RescheduleServiceOrder($id, '2026-12-20', 'afternoon', 'Customer not available'));
    expect($repo->orders[$id]->status())->toBe(ServiceStatus::Rescheduled);

    (new CancelServiceOrderHandler($repo, $events))->handle(new CancelServiceOrder($id, 'Duplicate'));
    expect($repo->orders[$id]->status())->toBe(ServiceStatus::Cancelled);
});

it('consulta el detalle y la lista paginada por handlers', function (): void {
    $repo = serviceInMemoryRepo();
    $events = serviceRecordEvents();
    (new CreateServiceOrderHandler($repo, $events))->handle(new CreateServiceOrder(
        type: 'install',
        customerName: 'Ana',
        address: 'Calle 1',
        scheduledDate: '2026-12-10',
        window: 'morning',
        technicianId: '42',
    ));
    $id = array_keys($repo->orders)[0];

    $view = (new GetServiceOrderHandler($repo))->handle(new GetServiceOrder($id));
    expect($view)->toBeInstanceOf(ServiceOrderView::class);

    $page = (new ListServiceOrdersHandler($repo))->handle(new ListServiceOrders(technicianId: '42', limit: 10, offset: 0));
    expect($page)->toBeInstanceOf(Page::class)
        ->and($page->total)->toBe(1);
});
