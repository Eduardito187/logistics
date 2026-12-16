<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Coverage\Presentation\Filament\Resource\ZoneResource;
use Logistics\Network\Presentation\Filament\Resources\LegResource;
use Logistics\Network\Presentation\Filament\Resources\NodeResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Hub de sección «La red»: la casa de los NODOS de la red logística, separados por TIPO (no todos mezclados).
 * En vez de un único ítem «Nodos» que vuelca 8 tipos revueltos, ofrece tarjetas grandes por familia —Tiendas,
 * Centros de distribución, Puntos de recojo, Almacenes, Hubs— que entran al directorio ya prefiltrado por esa
 * familia (la pestaña correspondiente de `ListNodes`). Suma corredores y zonas de cobertura de la red.
 *
 * Solo presentación: cada tarjeta apunta a un recurso real y aparece si el usuario puede acceder.
 */
final class NetworkHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    // Banda de hubs (Ola 9, ver DispatchHub): cuarto del grupo «Move goods» (estructura de red, uso menos diario).
    protected static ?int $navigationSort = -11;

    protected static string $routePath = '/network';

    public static function getNavigationLabel(): string
    {
        return __('The network');
    }

    public function getTitle(): string
    {
        return __('The network');
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public function hubEyebrow(): string
    {
        return __('The network');
    }

    public function hubTitle(): string
    {
        return __('What part of the network?');
    }

    public function hubSubtitle(): string
    {
        return __('Stores, distribution centers and pickup points — each kind on its own, not all mixed together.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            // Familias de nodo: cada tarjeta entra al directorio ya filtrado por su pestaña (activeTab de ListNodes).
            ['class' => NodeResource::class, 'label' => __('Stores'), 'description' => __('Physical stores: they receive, dispatch and allow pickup.'), 'icon' => 'heroicon-o-building-storefront', 'tone' => 'primary', 'params' => ['activeTab' => 'stores']],
            ['class' => NodeResource::class, 'label' => __('Distribution centers'), 'description' => __('The source and buffer of stock.'), 'icon' => 'heroicon-o-building-office-2', 'params' => ['activeTab' => 'distribution_centers']],
            ['class' => NodeResource::class, 'label' => __('Pickup points'), 'description' => __('Dedicated pickup spots, with no shop floor.'), 'icon' => 'heroicon-o-archive-box', 'params' => ['activeTab' => 'pickup_points']],
            ['class' => NodeResource::class, 'label' => __('Warehouses'), 'description' => __('Central, regional and bonded warehouses.'), 'icon' => 'heroicon-o-home-modern', 'params' => ['activeTab' => 'warehouses']],
            ['class' => NodeResource::class, 'label' => __('Hubs & agencies'), 'description' => __('Carrier handoff hubs and third-party agencies.'), 'icon' => 'heroicon-o-truck', 'params' => ['activeTab' => 'hubs']],
            ['class' => NodeResource::class, 'label' => __('All nodes'), 'description' => __('The whole network in one list.'), 'icon' => 'heroicon-o-map-pin'],
            ['class' => LegResource::class, 'label' => __('Corridors'), 'description' => __('The legs that connect the network.'), 'icon' => 'heroicon-o-arrows-right-left'],
            ['class' => ZoneResource::class, 'label' => __('Coverage zones'), 'description' => __('Where we deliver and its rules.'), 'icon' => 'heroicon-o-map'],
        ]);
    }
}
