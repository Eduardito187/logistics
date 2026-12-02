<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Event\ProductBarcodeReassigned;
use Logistics\Warehouse\Domain\Event\ProductBarcodeRegistered;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;

function productBarcodeNew(string $barcode = '7501234567890', string $sku = 'SKU-1', ?string $nodeId = null): ProductBarcode
{
    return ProductBarcode::register(ProductBarcodeId::generate(), $barcode, $sku, $nodeId);
}

it('registra un código apuntando a un SKU y graba ProductBarcodeRegistered', function (): void {
    $barcode = productBarcodeNew('7501234567890', 'SKU-1');

    expect($barcode->barcode())->toBe('7501234567890')
        ->and($barcode->sku())->toBe('SKU-1')
        ->and($barcode->nodeId())->toBeNull();

    $events = $barcode->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductBarcodeRegistered::class)
        ->and($events[0]->eventName())->toBe('warehouse.product_barcode_registered');
});

it('normaliza el código a trim + mayúsculas', function (): void {
    expect(productBarcodeNew('  abc-123 ', 'SKU-1')->barcode())->toBe('ABC-123');
});

it('normaliza un nodo vacío a null (mapeo global)', function (): void {
    expect(productBarcodeNew('7501234567890', 'SKU-1', '   ')->nodeId())->toBeNull();
});

it('rechaza un código de barras vacío', function (): void {
    expect(fn () => productBarcodeNew('   ', 'SKU-1'))->toThrow(WarehouseException::class);
});

it('rechaza un SKU vacío', function (): void {
    expect(fn () => productBarcodeNew('7501234567890', '  '))->toThrow(WarehouseException::class);
});

it('reasigna el código a otro SKU y graba ProductBarcodeReassigned', function (): void {
    $barcode = productBarcodeNew('7501234567890', 'SKU-1');
    $barcode->releaseEvents();

    $barcode->reassignTo('SKU-2');

    expect($barcode->sku())->toBe('SKU-2');
    $events = $barcode->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProductBarcodeReassigned::class)
        ->and($events[0]->previousSku)->toBe('SKU-1')
        ->and($events[0]->sku)->toBe('SKU-2');
});

it('rechaza reasignar al mismo SKU (sin efecto)', function (): void {
    $barcode = productBarcodeNew('7501234567890', 'SKU-1');

    expect(fn () => $barcode->reassignTo('SKU-1'))->toThrow(WarehouseException::class);
});
