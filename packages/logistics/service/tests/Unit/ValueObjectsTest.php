<?php

declare(strict_types=1);

use Logistics\Service\Domain\Exception\ServiceException;
use Logistics\Service\Domain\ValueObject\ChecklistItem;
use Logistics\Service\Domain\ValueObject\ServiceEvidence;
use Logistics\Service\Domain\ValueObject\ServiceOrigin;
use Logistics\Service\Domain\ValueObject\ServiceOriginKind;
use Logistics\Service\Domain\ValueObject\ServiceSchedule;
use Logistics\Service\Domain\ValueObject\ServiceStatus;
use Logistics\Service\Domain\ValueObject\ServiceType;

it('normaliza la agenda a medianoche y exige ventana', function (): void {
    $schedule = ServiceSchedule::of(new DateTimeImmutable('2026-12-10 14:33:00'), ' morning ');

    expect($schedule->date->format('Y-m-d H:i:s'))->toBe('2026-12-10 00:00:00')
        ->and($schedule->window)->toBe('morning')
        ->and($schedule->toArray())->toBe(['date' => '2026-12-10', 'window' => 'morning']);

    expect(fn () => ServiceSchedule::of(new DateTimeImmutable('2026-12-10'), '   '))
        ->toThrow(ServiceException::class);
});

it('exige referencia en el origen', function (): void {
    expect(fn () => ServiceOrigin::of(ServiceOriginKind::Shipment, ''))
        ->toThrow(ServiceException::class);

    $origin = ServiceOrigin::of(ServiceOriginKind::Shipment, 'SHP-9');
    expect($origin->toArray())->toBe(['kind' => 'shipment', 'reference' => 'SHP-9']);
});

it('valida el ítem del checklist y colapsa la nota vacía a null', function (): void {
    $item = ChecklistItem::of('Cabling checked', true, '  ');
    expect($item->note)->toBeNull()
        ->and($item->toArray())->toBe(['label' => 'Cabling checked', 'passed' => true, 'note' => null]);

    expect(fn () => ChecklistItem::of('', false))->toThrow(ServiceException::class);
});

it('filtra fotos vacías y exige al menos una en la evidencia', function (): void {
    $evidence = ServiceEvidence::of(['https://cdn.test/a.jpg', '', '  '], []);
    expect($evidence->photoUrls)->toBe(['https://cdn.test/a.jpg'])
        ->and($evidence->checklist)->toBe([]);

    expect(fn () => ServiceEvidence::of(['', '  '], []))->toThrow(ServiceException::class);
});

it('resuelve los enums ignorando la caja (case-insensitive)', function (): void {
    expect(ServiceType::fromLoose('INSTALL'))->toBe(ServiceType::Install)
        ->and(ServiceStatus::fromLoose('On_Site'))->toBe(ServiceStatus::OnSite)
        ->and(ServiceOriginKind::fromLoose('ORDER'))->toBe(ServiceOriginKind::Order);
});

it('marca los estados terminales', function (): void {
    expect(ServiceStatus::Resolved->isTerminal())->toBeTrue()
        ->and(ServiceStatus::Cancelled->isTerminal())->toBeTrue()
        ->and(ServiceStatus::Scheduled->isTerminal())->toBeFalse();
});
