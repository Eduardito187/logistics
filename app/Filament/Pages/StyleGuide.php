<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Logistics\Access\Presentation\Filament\Concerns\AdminOnly;

/**
 * Guía de estilo VIVA del admin DisTrack (Ola 8 — un solo sistema de diseño).
 *
 * Página interna, SOLO admin, que muestra en un mismo lugar las piezas canónicas del sistema de diseño:
 * los componentes del kit `distrack/*` (task-card en sus tonos, section-hub, empty-state), los badges en
 * los cuatro tonos y la paleta de tokens semánticos únicos `--ds-*`. Es la referencia para el equipo, para
 * que todo el admin se construya con la misma marca y no se reinventen tarjetas/colores sueltos.
 *
 * Gating admin-only (trait {@see AdminOnly}): un supervisor o un rol de campo no la ven. Solo presentación.
 */
final class StyleGuide extends Page
{
    use AdminOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-swatch';

    protected static ?int $navigationSort = 90;

    protected static string $routePath = '/style-guide';

    protected string $view = 'filament.pages.style-guide';

    public static function getNavigationLabel(): string
    {
        return __('Style guide');
    }

    public function getTitle(): string
    {
        return __('Style guide');
    }

    // Fuera del menú lateral (rediseño: solo hubs en la barra). Es una referencia de diseño interna (admin):
    // se llega por su URL directa (/style-guide) y por el buscador ⌘K; no necesita ocupar un ítem del menú.
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }
}
