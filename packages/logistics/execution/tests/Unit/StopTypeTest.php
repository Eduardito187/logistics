<?php

declare(strict_types=1);

use Logistics\Execution\Domain\ValueObject\StopType;

// Tipo de parada de la ruta: entrega (por defecto) o recojo. Contrato con abastecimiento (replenishment).

it('tiene los dos tipos con su backing value', function (): void {
    expect(StopType::Delivery->value)->toBe('delivery')
        ->and(StopType::Pickup->value)->toBe('pickup');
});

it('el tipo por defecto es entrega', function (): void {
    expect(StopType::default())->toBe(StopType::Delivery);
});

it('resuelve el tipo ignorando la caja (fromLoose)', function (): void {
    expect(StopType::fromLoose('PICKUP'))->toBe(StopType::Pickup)
        ->and(StopType::fromLoose('Delivery'))->toBe(StopType::Delivery)
        ->and(StopType::tryFromLoose('otro'))->toBeNull();
});
