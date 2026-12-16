<?php

declare(strict_types=1);

use App\Http\Support\AppVersion;

/**
 * Normalización de versión semántica de la app (X-App-Version) y comparación mínima.
 */
it('normaliza versiones válidas a MAJOR.MINOR.PATCH', function (): void {
    expect(AppVersion::normalize('1.4.2'))->toBe('1.4.2')
        ->and(AppVersion::normalize('v1.4'))->toBe('1.4.0')
        ->and(AppVersion::normalize('2'))->toBe('2.0.0')
        ->and(AppVersion::normalize('1.4.2+42'))->toBe('1.4.2')
        ->and(AppVersion::normalize('1.4.2-beta'))->toBe('1.4.2');
});

it('devuelve null para null o versiones mal formadas (deja pasar el request)', function (): void {
    expect(AppVersion::normalize(null))->toBeNull()
        ->and(AppVersion::normalize('no-es-version'))->toBeNull()
        ->and(AppVersion::normalize(''))->toBeNull();
});

it('isBelow compara dos versiones normalizadas', function (): void {
    expect(AppVersion::isBelow('1.0.0', '2.0.0'))->toBeTrue()
        ->and(AppVersion::isBelow('2.0.0', '1.0.0'))->toBeFalse()
        ->and(AppVersion::isBelow('1.4.2', '1.4.2'))->toBeFalse();
});
