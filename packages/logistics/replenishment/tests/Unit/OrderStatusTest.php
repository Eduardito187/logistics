<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\ValueObject\CollectionOrderStatus;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderStatus;

/**
 * Enums de estado: etiquetas en inglés (regla 5) y lectura tolerante a la caja (CaseInsensitiveEnum).
 */
it('etiqueta los estados de abastecimiento en inglés', function (): void {
    expect(SupplyOrderStatus::Draft->label())->toBe('Draft')
        ->and(SupplyOrderStatus::Approved->label())->toBe('Approved')
        ->and(SupplyOrderStatus::InTransit->label())->toBe('In transit')
        ->and(SupplyOrderStatus::Received->label())->toBe('Received')
        ->and(SupplyOrderStatus::Cancelled->label())->toBe('Cancelled');
});

it('etiqueta los estados de recojo en inglés', function (): void {
    expect(CollectionOrderStatus::Draft->label())->toBe('Draft')
        ->and(CollectionOrderStatus::Dispatched->label())->toBe('Dispatched')
        ->and(CollectionOrderStatus::Completed->label())->toBe('Completed')
        ->and(CollectionOrderStatus::Cancelled->label())->toBe('Cancelled');
});

it('lee el estado ignorando la caja del texto persistido', function (): void {
    expect(SupplyOrderStatus::fromLoose('IN_TRANSIT'))->toBe(SupplyOrderStatus::InTransit)
        ->and(CollectionOrderStatus::fromLoose('Dispatched'))->toBe(CollectionOrderStatus::Dispatched);
});
