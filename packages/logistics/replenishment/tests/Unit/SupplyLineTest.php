<?php

declare(strict_types=1);

use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\SupplyLine;

/**
 * Value object SupplyLine: SKU en mayúsculas y sin espacios, cantidad positiva, ida y vuelta a primitivos.
 */
it('normaliza el SKU a mayúsculas y recorta espacios', function (): void {
    $line = SupplyLine::of('  dis-123  ', 5);

    expect($line->sku)->toBe('DIS-123')
        ->and($line->quantity)->toBe(5);
});

it('rechaza un SKU vacío', function (): void {
    expect(fn () => SupplyLine::of('   ', 3))
        ->toThrow(ReplenishmentException::class);
});

it('rechaza una cantidad no positiva', function (int $quantity): void {
    expect(fn () => SupplyLine::of('DIS-1', $quantity))
        ->toThrow(ReplenishmentException::class);
})->with([0, -1, -50]);

it('reconstituye desde su forma primitiva y vuelve a ella', function (): void {
    $line = SupplyLine::fromArray(['sku' => 'dis-9', 'quantity' => 12]);

    expect($line->toArray())->toBe(['sku' => 'DIS-9', 'quantity' => 12]);
});
