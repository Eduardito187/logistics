<?php

declare(strict_types=1);

use Logistics\Carriers\Infrastructure\ReadSide\NullShiftCatalog;

/**
 * Cobertura del catálogo de turnos NULO (fail-open): el puente que usa carriers mientras capacity no publica
 * su implementación real de ShiftCatalog. Devuelve "sin turnos" para que la programación de viajes
 * tercerizados NO bloquee.
 */
it('no encuentra ningún turno (devuelve null)', function (): void {
    $catalog = new NullShiftCatalog;

    expect($catalog->findShift('mun-1', 'carrier', 'turno-maniana'))->toBeNull();
});

it('devuelve una lista vacía de turnos para cualquier municipio', function (): void {
    $catalog = new NullShiftCatalog;

    expect($catalog->shiftsFor('mun-1', 'carrier'))->toBe([]);
});
