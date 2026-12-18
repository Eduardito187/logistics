<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\ValueObject\DeviceContext;
use Logistics\Execution\Domain\ValueObject\GeoPoint;
use Logistics\Execution\Domain\ValueObject\ReceivedUnit;

/*
| VO del escaneo inmutable de recepción de un bulto en el nodo. Se prueba el named constructor record():
| recorta espacios, exige unitId e idempotencyKey, acepta GPS opcional y, sin posición, descarta
| precisión e instante de captura (no se persiste metadata de una posición inexistente).
*/

function recDevice(): DeviceContext
{
    return DeviceContext::of('device-1', 'user-1');
}

it('registra un bulto recibido con GPS, precisión e instante de captura', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T08:00:00+00:00');
    $capturedAt = new DateTimeImmutable('2026-12-17T07:59:50+00:00');
    $geo = GeoPoint::of(-16.5, -68.15);

    $unit = ReceivedUnit::record('  unit-9  ', $geo, recDevice(), $occurredAt, '  key-abc  ', 12.5, $capturedAt);

    expect($unit->unitId)->toBe('unit-9')
        ->and($unit->idempotencyKey)->toBe('key-abc')
        ->and($unit->geo)->toBe($geo)
        ->and($unit->device->deviceId)->toBe('device-1')
        ->and($unit->occurredAt)->toBe($occurredAt)
        ->and($unit->accuracyM)->toBe(12.5)
        ->and($unit->locationCapturedAt)->toBe($capturedAt);
});

it('sin GPS descarta la precisión y el instante de captura', function (): void {
    $occurredAt = new DateTimeImmutable('2026-12-17T08:00:00+00:00');

    $unit = ReceivedUnit::record('unit-9', null, recDevice(), $occurredAt, 'key-abc', 9.0, new DateTimeImmutable('2026-12-17T07:00:00+00:00'));

    expect($unit->geo)->toBeNull()
        ->and($unit->accuracyM)->toBeNull()
        ->and($unit->locationCapturedAt)->toBeNull();
});

it('rechaza un unitId vacío', function (): void {
    ReceivedUnit::record('   ', null, recDevice(), new DateTimeImmutable('2026-12-17T08:00:00+00:00'), 'key-abc');
})->throws(ExecutionException::class);

it('rechaza una clave de idempotencia vacía', function (): void {
    ReceivedUnit::record('unit-9', null, recDevice(), new DateTimeImmutable('2026-12-17T08:00:00+00:00'), '   ');
})->throws(ExecutionException::class);

it('rechaza una precisión de GPS negativa', function (): void {
    ReceivedUnit::record('unit-9', GeoPoint::of(-16.5, -68.15), recDevice(), new DateTimeImmutable('2026-12-17T08:00:00+00:00'), 'key-abc', -1.0);
})->throws(ExecutionException::class);
