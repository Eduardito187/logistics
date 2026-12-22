<?php

declare(strict_types=1);

use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Domain\ValueObject\ProductImageUrl;

/**
 * URL opcional de la imagen del producto de una línea: se guarda solo si viene http(s), recortada.
 */
it('acepta una URL https y la guarda recortada', function (): void {
    $url = ProductImageUrl::of('  https://cdn.dismac.com.bo/p/123.jpg  ');

    expect($url->value)->toBe('https://cdn.dismac.com.bo/p/123.jpg')
        ->and((string) $url)->toBe('https://cdn.dismac.com.bo/p/123.jpg');
});

it('acepta una URL http', function (): void {
    expect(ProductImageUrl::of('https://cdn.dismac.com.bo/p/1.png')->value)
        ->toBe('https://cdn.dismac.com.bo/p/1.png');
});

it('rechaza una URL vacía o solo espacios', function (string $value): void {
    expect(fn () => ProductImageUrl::of($value))->toThrow(ShipmentsException::class);
})->with([
    'vacía' => [''],
    'espacios' => ['   '],
]);

it('rechaza un esquema que no es http(s)', function (): void {
    expect(fn () => ProductImageUrl::of('ftp://cdn/x.jpg'))->toThrow(ShipmentsException::class);
    expect(fn () => ProductImageUrl::of('/relativa/x.jpg'))->toThrow(ShipmentsException::class);
});

it('rechaza una URL que excede el máximo de caracteres', function (): void {
    $tooLong = 'https://cdn/'.str_repeat('a', 2048);

    expect(fn () => ProductImageUrl::of($tooLong))->toThrow(ShipmentsException::class);
});

it('fromNullable devuelve null ante null, vacío o solo espacios', function (): void {
    expect(ProductImageUrl::fromNullable(null))->toBeNull()
        ->and(ProductImageUrl::fromNullable(''))->toBeNull()
        ->and(ProductImageUrl::fromNullable('   '))->toBeNull();
});

it('fromNullable construye la URL cuando el valor es válido', function (): void {
    $url = ProductImageUrl::fromNullable('https://cdn/x.jpg');

    expect($url)->toBeInstanceOf(ProductImageUrl::class)
        ->and($url->value)->toBe('https://cdn/x.jpg');
});

it('fromNullable sigue validando el esquema de una URL no vacía', function (): void {
    expect(fn () => ProductImageUrl::fromNullable('ftp://cdn/x.jpg'))->toThrow(ShipmentsException::class);
});
