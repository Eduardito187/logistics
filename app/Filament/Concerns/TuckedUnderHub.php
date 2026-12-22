<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Navigation\SectionHubMap;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Throwable;

/**
 * Breadcrumbs de una página «tucada» (fuera del menú global, alcanzada desde un hub de sección). Arma el
 * rastro completo «Grupo → Hub → Página» para saber SIEMPRE dónde se está y cómo se llegó, usando el mapa
 * único {@see SectionHubMap}. Si la página no cuelga de ningún hub, cae al comportamiento simple (el título).
 *
 * La página solo tiene que `use` este trait; su hub padre sale del mapa, no se declara acá. El hub padre
 * además queda resaltado en el menú (eso lo resuelve el patrón de ruta activa del hub, ver SectionHubMap).
 * Solo presentación.
 *
 * @phpstan-require-extends Page
 */
trait TuckedUnderHub
{
    /**
     * @return array<string | Htmlable>
     */
    public function getBreadcrumbs(): array
    {
        $hub = SectionHubMap::parentOf(static::class);

        if ($hub === null) {
            return [$this->getTitle()];
        }

        $trail = [];

        try {
            $group = $hub::getNavigationGroup();
            if (is_string($group) && $group !== '') {
                $trail[] = $group;
            }

            $trail[$hub::getUrl()] = $hub::getNavigationLabel();
        } catch (Throwable) {
            // Si el hub no resuelve su grupo/URL (ruta aún no registrada, etc.), se omite su tramo del rastro.
        }

        $trail[] = $this->getTitle();

        return $trail;
    }
}
