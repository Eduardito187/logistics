<?php

declare(strict_types=1);

use Logistics\Telemetry\Domain\ValueObject\PingSource;

/**
 * Cobertura del VO de dominio PingSource (Patrón A del brief): enum puro, sin BD. Verifica cada case, la
 * resolución desde el valor crudo y la etiqueta en inglés para el admin/consola (regla 5).
 */
it('resuelve cada origen de ping desde su valor', function (): void {
    expect(PingSource::from('app'))->toBe(PingSource::App)
        ->and(PingSource::from('integration'))->toBe(PingSource::Integration)
        ->and(PingSource::tryFrom('desconocido'))->toBeNull();
});

it('expone exactamente los dos orígenes esperados', function (): void {
    expect(PingSource::cases())->toHaveCount(2);
});

it('devuelve la etiqueta en inglés de cada origen', function (PingSource $source, string $label): void {
    expect($source->label())->toBe($label);
})->with([
    'app' => [PingSource::App, 'Driver app'],
    'integración' => [PingSource::Integration, 'Integration'],
]);
