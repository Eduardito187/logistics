<?php

declare(strict_types=1);

use Logistics\Execution\Domain\ValueObject\RouteLifecycleSnapshot;

/*
| VO de solo-datos: la foto del ciclo de vida de una ruta tal como viene de la persistencia. No valida
| (eso ya pasó al grabar el agregado); solo agrupa inicio/cierre y odómetros. Se prueba que por defecto
| cada campo es null y que conserva los valores que recibe.
*/

it('por defecto deja todos los campos en null', function (): void {
    $snapshot = new RouteLifecycleSnapshot;

    expect($snapshot->startedAt)->toBeNull()
        ->and($snapshot->closedAt)->toBeNull()
        ->and($snapshot->startOdometerKm)->toBeNull()
        ->and($snapshot->closeOdometerKm)->toBeNull();
});

it('conserva inicio, cierre y odómetros informados', function (): void {
    $startedAt = new DateTimeImmutable('2026-12-17T06:00:00+00:00');
    $closedAt = new DateTimeImmutable('2026-12-17T18:30:00+00:00');

    $snapshot = new RouteLifecycleSnapshot($startedAt, $closedAt, 1000.0, 1180.5);

    expect($snapshot->startedAt)->toBe($startedAt)
        ->and($snapshot->closedAt)->toBe($closedAt)
        ->and($snapshot->startOdometerKm)->toBe(1000.0)
        ->and($snapshot->closeOdometerKm)->toBe(1180.5);
});
