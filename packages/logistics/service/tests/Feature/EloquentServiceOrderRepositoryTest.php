<?php

declare(strict_types=1);

use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceType;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Repository\EloquentServiceOrderRepository;

/**
 * Persistencia real del repositorio de órdenes de servicio contra PostgreSQL (upsert, checklist, filtros,
 * paginación). Skip sin el stack booteado dentro de los containers.
 */
beforeEach(function (): void {
    $this->repo = new EloquentServiceOrderRepository;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere el stack de Laravel booteado dentro de los containers.',
);

it('persiste y reconstituye una orden con evidencia', function (): void {
    $id = $this->repo->nextIdentity();
    $order = ServiceOrder::create(
        $id,
        $this->repo->nextCode(),
        ServiceType::Repair,
        'Carlos Mendez',
        null,
        'Calle 2',
        ServiceOrigin::of(ServiceOriginKind::Order, 'ORD-33'),
        ServiceSchedule::of(new DateTimeImmutable('2026-12-10'), 'morning'),
        '42',
    );
    $order->markOnSite();
    $order->resolve(ServiceEvidence::of(['https://cdn.test/a.jpg'], [ChecklistItem::of('Works', true)]));

    $this->repo->save($order);

    $loaded = $this->repo->findById($id);
    expect($loaded)->not->toBeNull()
        ->and($loaded->status()->value)->toBe('resolved')
        ->and($loaded->origin()?->reference)->toBe('ORD-33')
        ->and($loaded->evidence()?->photoUrls)->toBe(['https://cdn.test/a.jpg'])
        ->and($loaded->evidence()?->checklist)->toHaveCount(1);
});

it('filtra por técnico y estado, y pagina', function (): void {
    foreach (['scheduled', 'resolved'] as $i => $status) {
        $id = $this->repo->nextIdentity();
        $order = ServiceOrder::create(
            $id,
            $this->repo->nextCode(),
            ServiceType::Install,
            'Customer '.$i,
            null,
            'Calle '.$i,
            null,
            ServiceSchedule::of(new DateTimeImmutable('2026-12-1'.$i), 'morning'),
            '42',
        );
        if ($status === 'resolved') {
            $order->markOnSite();
            $order->resolve(ServiceEvidence::of(['https://cdn.test/a.jpg']));
        }
        $this->repo->save($order);
    }

    expect($this->repo->countBy('42'))->toBe(2)
        ->and($this->repo->countBy('42', null, 'resolved'))->toBe(1)
        ->and($this->repo->listBy('42', null, null, 1, 0))->toHaveCount(1);
});
