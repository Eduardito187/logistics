<?php

declare(strict_types=1);

use Commerce\Catalog\Domain\Exception\CatalogException;
use Commerce\Catalog\Domain\ValueObject\Barcode;
use Commerce\Catalog\Domain\ValueObject\Barcodes;
use Commerce\Catalog\Domain\ValueObject\Gtin;
use Commerce\Catalog\Domain\ValueObject\PackLevel;

it('Barcode normaliza un sku vacío a null (= SKU canónico)', function (): void {
    $barcode = Barcode::of(Gtin::of('96385074'), PackLevel::Each, '   ');

    expect($barcode->sku)->toBeNull()
        ->and($barcode->toArray())->toBe([
            'gtin' => '96385074',
            'pack_level' => 'each',
            'sku' => null,
        ]);
});

it('Barcode::fromArray reconstituye tolerante y aplica el nivel por defecto', function (): void {
    $barcode = Barcode::fromArray(['gtin' => '96385074', 'sku' => 'SKU-A']);

    expect($barcode->packLevel)->toBe(PackLevel::Each)
        ->and($barcode->sku)->toBe('SKU-A');
});

it('Barcodes::of rechaza dos códigos con el mismo GTIN', function (): void {
    expect(fn () => Barcodes::of([
        Barcode::of(Gtin::of('96385074'), PackLevel::Each),
        Barcode::of(Gtin::of('96385074'), PackLevel::Case),
    ]))->toThrow(CatalogException::class);
});

it('Barcodes serializa, compara por valor y expone la lista', function (): void {
    $barcodes = Barcodes::of([
        Barcode::of(Gtin::of('96385074'), PackLevel::Each),
        Barcode::of(Gtin::of('4006381333931'), PackLevel::Case, 'SKU-BOX'),
    ]);

    expect($barcodes->isEmpty())->toBeFalse()
        ->and($barcodes->all())->toHaveCount(2)
        ->and($barcodes->toArray())->toBe([
            ['gtin' => '96385074', 'pack_level' => 'each', 'sku' => null],
            ['gtin' => '4006381333931', 'pack_level' => 'case', 'sku' => 'SKU-BOX'],
        ])
        ->and($barcodes->equals(Barcodes::fromArray($barcodes->toArray())))->toBeTrue()
        ->and($barcodes->equals(Barcodes::empty()))->toBeFalse();

    expect(Barcodes::empty()->isEmpty())->toBeTrue();
});

it('Barcodes::fromArray descarta entradas sucias y deduplica por GTIN', function (): void {
    $barcodes = Barcodes::fromArray([
        ['gtin' => '96385074', 'pack_level' => 'each'],
        ['gtin' => '96385074', 'pack_level' => 'case'],
        ['gtin' => '---', 'pack_level' => 'each'],
    ]);

    expect($barcodes->all())->toHaveCount(1)
        ->and($barcodes->all()[0]->gtin->value)->toBe('96385074')
        ->and($barcodes->all()[0]->packLevel)->toBe(PackLevel::Each);
});
