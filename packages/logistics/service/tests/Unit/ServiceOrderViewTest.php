<?php

declare(strict_types=1);

use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceType;

it('proyecta una orden resuelta a primitivos', function (): void {
    $order = ServiceOrder::create(
        ServiceOrderId::generate(),
        'SVC-000010',
        ServiceType::Repair,
        'Lucia Rojas',
        'acct-7',
        'Calle 2',
        ServiceOrigin::of(ServiceOriginKind::Shipment, 'SHP-77'),
        ServiceSchedule::of(new DateTimeImmutable('2026-12-11'), 'afternoon'),
        '42',
    );
    $order->markOnSite();
    $order->resolve(ServiceEvidence::of(['https://cdn.test/a.jpg'], [ChecklistItem::of('Works', true, 'ok')]));

    $view = ServiceOrderView::fromDomain($order);
    $array = $view->toArray();

    expect($array['code'])->toBe('SVC-000010')
        ->and($array['type'])->toBe('repair')
        ->and($array['customer_name'])->toBe('Lucia Rojas')
        ->and($array['customer_id'])->toBe('acct-7')
        ->and($array['origin_kind'])->toBe('shipment')
        ->and($array['origin_reference'])->toBe('SHP-77')
        ->and($array['technician_id'])->toBe('42')
        ->and($array['scheduled_date'])->toBe('2026-12-11')
        ->and($array['window'])->toBe('afternoon')
        ->and($array['status'])->toBe('resolved')
        ->and($array['photo_urls'])->toBe(['https://cdn.test/a.jpg'])
        ->and($array['checklist'])->toBe([['label' => 'Works', 'passed' => true, 'note' => 'ok']]);
});

it('proyecta una orden independiente sin evidencia', function (): void {
    $order = ServiceOrder::create(
        ServiceOrderId::generate(),
        'SVC-000011',
        ServiceType::Install,
        'Pedro Suarez',
        null,
        'Calle 3',
        null,
        ServiceSchedule::of(new DateTimeImmutable('2026-12-12'), 'morning'),
    );

    $array = ServiceOrderView::fromDomain($order)->toArray();

    expect($array['origin_kind'])->toBeNull()
        ->and($array['origin_reference'])->toBeNull()
        ->and($array['technician_id'])->toBeNull()
        ->and($array['photo_urls'])->toBe([])
        ->and($array['checklist'])->toBe([]);
});
