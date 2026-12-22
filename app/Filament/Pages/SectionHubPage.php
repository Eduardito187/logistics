<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\BuildsTaskCards;
use App\Filament\Navigation\SectionHubMap;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

/**
 * Base de los HUBS DE SECCIÓN: la "home de un área" (La red, Pedidos, Flota…). Misma mentalidad que la home
 * principal (`SimpleStart`), aplicada a cada frente: encabezado llano + pocas TARJETAS DE TAREA grandes,
 * filtradas por permiso, en vez de una lista densa de recursos.
 *
 * Una subclase solo declara su título y sus candidatas (`cards()`); la vista y el gating por rol salen de acá.
 * Es solo presentación: no toca dominio. Cada tarjeta apunta a un recurso/página y aparece si `canAccess()` pasa.
 */
abstract class SectionHubPage extends Page
{
    use BuildsTaskCards;

    protected string $view = 'filament.pages.section-hub';

    /** Cualquier cuenta que pueda entrar al admin ve los hubs (cada tarjeta se filtra por su propio acceso). */
    public static function canAccess(): bool
    {
        return Auth::user() instanceof User;
    }

    /**
     * Un hub queda ACTIVO en el menú no solo en su propia página, sino también cuando se está en cualquiera
     * de sus páginas/recursos hijos tucados (ver {@see SectionHubMap}). Así el ítem padre del menú se
     * mantiene resaltado y su grupo abierto al entrar a una opción alcanzada desde el hub.
     *
     * @return list<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string | array
    {
        return SectionHubMap::activeRoutePatternsFor(static::class);
    }

    // El encabezado propio del hub hace de título; se suprime el header por defecto de la página.
    public function getHeading(): string
    {
        return '';
    }

    /** Línea chica sobre el título (área/contexto). Null = sin eyebrow. */
    public function hubEyebrow(): ?string
    {
        return null;
    }

    /** Pregunta/título grande del hub. */
    abstract public function hubTitle(): string;

    /** Línea de apoyo opcional bajo el título. */
    public function hubSubtitle(): ?string
    {
        return null;
    }

    /**
     * Tarjetas de tarea del hub, ya filtradas por permiso. La subclase devuelve las candidatas
     * (ver {@see BuildsTaskCards::resolveTaskCards()}).
     *
     * @return list<array{label: string, description: ?string, icon: ?string, url: string, tone: string, badge: ?string, badgeTone: string}>
     */
    abstract public function cards(): array;
}
