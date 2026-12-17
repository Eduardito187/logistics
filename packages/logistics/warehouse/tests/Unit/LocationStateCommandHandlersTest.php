<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocation;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocationHandler;
use Logistics\Warehouse\Application\Command\DeactivateLocation\DeactivateLocation;
use Logistics\Warehouse\Application\Command\DeactivateLocation\DeactivateLocationHandler;
use Logistics\Warehouse\Application\Command\SetLocationKind\SetLocationKind;
use Logistics\Warehouse\Application\Command\SetLocationKind\SetLocationKindHandler;
use Logistics\Warehouse\Application\Command\SetNodeLayout\SetNodeLayout;
use Logistics\Warehouse\Application\Command\SetNodeLayout\SetNodeLayoutHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationKind;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseLocationRepo(), warehouseHandlerOutbox() y warehouseHandlerClock() viven en
// CreateLocationHandlerTest (mismo proceso Pest).

/**
 * Siembra una ubicación nueva (activa) en el repo en memoria y devuelve su id como string.
 */
function warehouseSeedLocation(object $repo): string
{
    $location = WarehouseLocation::create(
        WarehouseLocationId::generate(),
        '0190a0b0-0000-7000-8000-0000000000aa',
        'A-01-03-B',
        LocationPath::of('A', '01', '03', 'B'),
    );
    $location->releaseEvents();
    $repo->save($location);

    return $location->id()->toString();
}

/**
 * Repo de layouts en memoria que captura el upsert.
 *
 * @return NodeLayoutRepository&object{saved: list<NodeLayout>}
 */
function warehouseNodeLayoutRepo(): NodeLayoutRepository
{
    return new class implements NodeLayoutRepository
    {
        /** @var list<NodeLayout> */
        public array $saved = [];

        public function save(NodeLayout $layout): void
        {
            $this->saved[] = $layout;
        }

        public function findByNode(string $nodeId): ?NodeLayout
        {
            return $this->saved[0] ?? null;
        }
    };
}

it('DeactivateLocation pone la ubicación fuera de uso y publica el evento', function (): void {
    $repo = warehouseLocationRepo();
    $id = warehouseSeedLocation($repo);
    $outbox = warehouseHandlerOutbox();
    $handler = new DeactivateLocationHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new DeactivateLocation($id));

    expect($repo->findById(WarehouseLocationId::fromString($id))->isActive())->toBeFalse()
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_deactivated');
});

it('DeactivateLocation rechaza una ubicación inexistente', function (): void {
    $repo = warehouseLocationRepo();
    $handler = new DeactivateLocationHandler($repo, new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()));

    expect(fn () => $handler->handle(new DeactivateLocation('0190a0b0-0000-7000-8000-00000000ffff')))
        ->toThrow(WarehouseException::class);
});

it('ActivateLocation reactiva una ubicación inactiva y publica el evento', function (): void {
    $repo = warehouseLocationRepo();
    $id = warehouseSeedLocation($repo);
    // La deja inactiva primero (activar sobre activa es un error de dominio).
    $location = $repo->findById(WarehouseLocationId::fromString($id));
    $location->deactivate();
    $location->releaseEvents();

    $outbox = warehouseHandlerOutbox();
    $handler = new ActivateLocationHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new ActivateLocation($id));

    expect($repo->findById(WarehouseLocationId::fromString($id))->isActive())->toBeTrue()
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.location_activated');
});

it('ActivateLocation rechaza una ubicación inexistente', function (): void {
    $repo = warehouseLocationRepo();
    $handler = new ActivateLocationHandler($repo, new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()));

    expect(fn () => $handler->handle(new ActivateLocation('0190a0b0-0000-7000-8000-00000000ffff')))
        ->toThrow(WarehouseException::class);
});

it('SetLocationKind fija el tipo físico y guarda sin tocar el outbox', function (): void {
    $repo = warehouseLocationRepo();
    $id = warehouseSeedLocation($repo);
    $outbox = warehouseHandlerOutbox();
    $handler = new SetLocationKindHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new SetLocationKind($id, 'cabinet'));

    expect($repo->findById(WarehouseLocationId::fromString($id))->kind())->toBe(LocationKind::Cabinet)
        ->and($outbox->messages)->toBe([]);
});

it('SetLocationKind rechaza una ubicación inexistente', function (): void {
    $repo = warehouseLocationRepo();
    $handler = new SetLocationKindHandler($repo, new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()));

    expect(fn () => $handler->handle(new SetLocationKind('0190a0b0-0000-7000-8000-00000000ffff', 'shelf')))
        ->toThrow(WarehouseException::class);
});

it('SetNodeLayout persiste la envolvente del nodo con su punto de salida', function (): void {
    $repo = warehouseNodeLayoutRepo();
    $handler = new SetNodeLayoutHandler($repo);

    $handler->handle(new SetNodeLayout('0190a0b0-0000-7000-8000-0000000000aa', 40.0, 25.0, 8.0, 0.0, 0.0));

    expect($repo->saved)->toHaveCount(1)
        ->and($repo->saved[0]->width)->toBe(40.0)
        ->and($repo->saved[0]->depth)->toBe(25.0)
        ->and($repo->saved[0]->height)->toBe(8.0)
        ->and($repo->saved[0]->hasExit())->toBeTrue();
});

it('SetNodeLayout persiste un nodo sin punto de salida', function (): void {
    $repo = warehouseNodeLayoutRepo();
    $handler = new SetNodeLayoutHandler($repo);

    $handler->handle(new SetNodeLayout('0190a0b0-0000-7000-8000-0000000000aa', 10.0, 10.0, 4.0));

    expect($repo->saved)->toHaveCount(1)
        ->and($repo->saved[0]->hasExit())->toBeFalse();
});
