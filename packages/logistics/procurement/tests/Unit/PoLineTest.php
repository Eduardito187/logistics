<?php

declare(strict_types=1);

use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\PoLine;

it('crea una línea normalizando el SKU a mayúsculas', function (): void {
    $line = PoLine::of(' dis-wash-900 ', 10, 123450);

    expect($line->sku)->toBe('DIS-WASH-900')
        ->and($line->quantity)->toBe(10)
        ->and($line->unitCostCents)->toBe(123450)
        ->and($line->receivedQuantity)->toBe(0)
        ->and($line->outstanding())->toBe(10);
});

it('rechaza cantidad no positiva o costo negativo', function (callable $build): void {
    expect($build)->toThrow(ProcurementException::class);
})->with([
    'cantidad cero' => [fn () => PoLine::of('SKU-1', 0, 100)],
    'costo negativo' => [fn () => PoLine::of('SKU-1', 1, -1)],
    'sku vacío' => [fn () => PoLine::of('   ', 1, 100)],
]);

it('recibe sumando a lo recibido sin exceder lo ordenado', function (): void {
    $line = PoLine::of('SKU-1', 10, 100);

    $line = $line->receive(4);
    expect($line->receivedQuantity)->toBe(4)
        ->and($line->outstanding())->toBe(6)
        ->and($line->isFullyReceived())->toBeFalse();

    $line = $line->receive(6);
    expect($line->receivedQuantity)->toBe(10)
        ->and($line->isFullyReceived())->toBeTrue();
});

it('rechaza recibir más de lo ordenado', function (): void {
    $line = PoLine::of('SKU-1', 5, 100);

    expect(fn () => $line->receive(6))->toThrow(ProcurementException::class, 'supera');
});

it('round-trips por su forma primitiva', function (): void {
    $line = PoLine::of('SKU-1', 10, 100, 3);
    $back = PoLine::fromArray($line->toArray());

    expect($back->toArray())->toBe([
        'sku' => 'SKU-1',
        'quantity' => 10,
        'unit_cost_cents' => 100,
        'received_quantity' => 3,
    ]);
});
