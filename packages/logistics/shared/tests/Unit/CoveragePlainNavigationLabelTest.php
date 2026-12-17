<?php

declare(strict_types=1);

use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Cobertura del trait PlainNavigationLabel (Patrón A del brief): lógica pura de presentación, sin BD ni
 * Filament. El trait devuelve la etiqueta plural ya traducida SIN recapitalizar; si el recurso define una
 * etiqueta explícita, esa gana. Se ejercita con clases de prueba que usan el trait.
 */

/** Recurso de prueba SIN etiqueta explícita: cae a la etiqueta plural. */
class PlainNavLabelFallbackStub
{
    use PlainNavigationLabel;

    public static ?string $navigationLabel = null;

    public static function getPluralModelLabel(): string
    {
        return 'Días bloqueados';
    }
}

/** Recurso de prueba CON etiqueta explícita: esa gana sobre la plural. */
class PlainNavLabelExplicitStub
{
    use PlainNavigationLabel;

    public static ?string $navigationLabel = 'Mi etiqueta';

    public static function getPluralModelLabel(): string
    {
        return 'Días bloqueados';
    }
}

it('cae a la etiqueta plural sin recapitalizar cuando no hay etiqueta explícita', function (): void {
    expect(PlainNavLabelFallbackStub::getNavigationLabel())->toBe('Días bloqueados');
});

it('respeta la etiqueta explícita del recurso por sobre la plural', function (): void {
    expect(PlainNavLabelExplicitStub::getNavigationLabel())->toBe('Mi etiqueta');
});
