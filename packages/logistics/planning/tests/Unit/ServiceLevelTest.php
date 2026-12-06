<?php

declare(strict_types=1);

use Logistics\Planning\Domain\ValueObject\ServiceLevel;

/**
 * Nivel de servicio propio de Planificación: mapeo tolerante desde el string del envío, prioridad numérica
 * y bandera de urgencia. Es un enum liviano, sin acoplarse al contexto de Envíos.
 */
it('mapea el string del envío ignorando la caja', function (string $raw, ServiceLevel $expected): void {
    expect(ServiceLevel::fromShipment($raw))->toBe($expected);
})->with([
    'estándar' => ['standard', ServiceLevel::Standard],
    'express en mayúsculas' => ['EXPRESS', ServiceLevel::Express],
    'same_day con espacios' => ['  same_day  ', ServiceLevel::SameDay],
    'caja mixta' => ['Express', ServiceLevel::Express],
]);

it('cae en el default (standard) cuando el dato falta o es desconocido', function (?string $raw): void {
    expect(ServiceLevel::fromShipment($raw))->toBe(ServiceLevel::Standard);
})->with([
    'null' => [null],
    'vacío' => [''],
    'desconocido' => ['overnight'],
]);

it('ordena por prioridad same_day > express > standard', function (): void {
    expect(ServiceLevel::SameDay->priority())->toBe(2)
        ->and(ServiceLevel::Express->priority())->toBe(1)
        ->and(ServiceLevel::Standard->priority())->toBe(0);
});

it('marca como prioritario solo por encima del estándar', function (): void {
    expect(ServiceLevel::Standard->isPriority())->toBeFalse()
        ->and(ServiceLevel::Express->isPriority())->toBeTrue()
        ->and(ServiceLevel::SameDay->isPriority())->toBeTrue();
});

it('el default del enum es standard', function (): void {
    expect(ServiceLevel::default())->toBe(ServiceLevel::Standard);
});
