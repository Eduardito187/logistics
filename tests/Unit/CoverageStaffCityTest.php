<?php

declare(strict_types=1);

use App\Support\Staff\StaffCity;

// Cobertura de los helpers PUROS de ciudad (departamento) del personal: catálogo, normalización de código y
// nombre legible. Son delegaciones al value object Department (PHP puro, sin Laravel ni base), así que viven
// como Unit. El resolutor por nodo (ofNode) toca la base y se cubre en el Feature correspondiente.

it('expone los nueve departamentos como códigos válidos', function (): void {
    $codes = StaffCity::codes();

    expect($codes)->toContain('la_paz', 'santa_cruz', 'potosi')
        ->and($codes)->toHaveCount(9);
});

it('normaliza un código escrito de cualquier forma razonable', function (): void {
    expect(StaffCity::code('Santa Cruz'))->toBe('santa_cruz')
        ->and(StaffCity::code('potosí'))->toBe('potosi')
        ->and(StaffCity::code('LA_PAZ'))->toBe('la_paz');
});

it('devuelve null al normalizar un código inexistente, vacío o nulo', function (): void {
    expect(StaffCity::code('marte'))->toBeNull()
        ->and(StaffCity::code(''))->toBeNull()
        ->and(StaffCity::code(null))->toBeNull();
});

it('da el nombre legible de un código de ciudad', function (): void {
    expect(StaffCity::name('potosi'))->toBe('Potosí')
        ->and(StaffCity::name('la_paz'))->toBe('La Paz');
});

it('devuelve null como nombre cuando el código no existe o viene vacío', function (): void {
    expect(StaffCity::name('marte'))->toBeNull()
        ->and(StaffCity::name(null))->toBeNull()
        ->and(StaffCity::name(''))->toBeNull();
});
