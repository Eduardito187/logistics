<?php

declare(strict_types=1);

use Commerce\Catalog\Domain\Exception\CatalogException;
use Commerce\Catalog\Domain\ValueObject\Gtin;

const GTINTEST_EAN13_A = '4006381333930';
const GTINTEST_EAN13_B = '4006381333931';

it('Gtin::of acepta los cuatro largos GS1 con dígito verificador válido', function (string $raw): void {
    expect(Gtin::of($raw)->value)->toBe($raw);
})->with([
    'EAN-8' => ['96385074'],
    'UPC-A (12)' => ['036000291452'],
    'EAN-13' => [GTINTEST_EAN13_B],
    'GTIN-14' => ['10614141000415'],
]);

it('Gtin::of normaliza separadores y espacios antes de validar', function (): void {
    expect(Gtin::of(' 4006381333931 ')->value)->toBe(GTINTEST_EAN13_B)
        ->and(Gtin::of('400-6381-333931')->value)->toBe(GTINTEST_EAN13_B);
});

it('Gtin::of rechaza vacío, largo inválido y dígito verificador incorrecto', function (string $raw): void {
    expect(fn () => Gtin::of($raw))->toThrow(CatalogException::class);
})->with([
    'vacío' => [''],
    'solo letras' => ['abcd'],
    'largo no GS1' => ['12345'],
    'check EAN-13 malo' => [GTINTEST_EAN13_A],
    'check UPC malo' => ['036000291453'],
]);

it('Gtin::ofTolerant deja solo dígitos sin exigir largo ni dígito verificador', function (): void {
    expect(Gtin::ofTolerant('abc123')->value)->toBe('123')
        ->and(Gtin::ofTolerant('  12-34  ')->value)->toBe('1234')
        ->and(Gtin::ofTolerant(GTINTEST_EAN13_A)->value)->toBe(GTINTEST_EAN13_A);
});

it('Gtin::ofTolerant rechaza una entrada sin ningún dígito', function (): void {
    expect(fn () => Gtin::ofTolerant('---'))->toThrow(CatalogException::class);
});

it('Gtin compara por valor y se castea a string', function (): void {
    $a = Gtin::of(GTINTEST_EAN13_B);
    $b = Gtin::of(GTINTEST_EAN13_B);
    $c = Gtin::of('96385074');

    expect($a->equals($b))->toBeTrue()
        ->and($a->equals($c))->toBeFalse()
        ->and((string) $a)->toBe(GTINTEST_EAN13_B);
});
