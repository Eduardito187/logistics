<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Logistics\Fleet\Presentation\Filament\Resources\VehicleResource;
use Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard;
use Logistics\FleetOps\Presentation\Filament\Resources\FuelPriceResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;
use Logistics\Telemetry\Presentation\Filament\Resources\GeofenceResource;

/**
 * Hub de sección «Fleet & people»: la casa del frente de FLOTA Y PERSONAS. En vez de volcar vehículos,
 * precios de combustible, geocercas, mapa en vivo, costos y directorios como una lista densa de ítems en
 * el menú, ofrece pocas TARJETAS grandes y llanas que entran directo a cada herramienta del frente —ver la
 * flota en el mapa, la salud de la flota, los vehículos, las personas, el transporte, el combustible y las
 * zonas del mapa—. Misma mentalidad que la home principal, aplicada a este frente.
 *
 * Solo presentación: cada tarjeta apunta a un recurso/página real y aparece si el usuario puede acceder.
 */
final class FleetHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    // Banda de hubs (Ola 9, ver DispatchHub): único hub del grupo «Fleet & people» → lidera en -14. Tras el
    // rediseño del menú (solo hubs en la barra), el mapa en vivo y la salud de la flota viven como tarjetas
    // de este hub, no como ítems sueltos; el sort negativo se conserva como guarda del orden.
    protected static ?int $navigationSort = -14;

    protected static string $routePath = '/fleet-hub';

    public static function getNavigationLabel(): string
    {
        return __('Fleet & people');
    }

    public function getTitle(): string
    {
        return __('Fleet & people');
    }

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public function hubEyebrow(): string
    {
        return __('Fleet & people');
    }

    public function hubTitle(): string
    {
        return __('What do you need from the fleet?');
    }

    public function hubSubtitle(): string
    {
        return __('Vehicles, people, transport, costs and the live map — each tool on its own card.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => LiveFleetMap::class, 'label' => __('Live fleet map'), 'description' => __('See the whole fleet on the map in real time.'), 'icon' => 'heroicon-o-map', 'tone' => 'primary'],
            ['class' => FleetCostDashboard::class, 'label' => __('Fleet health'), 'description' => __('Maintenance, documents and fuel that need attention.'), 'icon' => 'heroicon-o-heart'],
            ['class' => VehicleResource::class, 'label' => __('Vehicles'), 'description' => __('Register trucks and manage their status.'), 'icon' => 'heroicon-o-truck'],
            ['class' => PersonnelDirectory::class, 'label' => __('People directory'), 'description' => __('Drivers, helpers and users in one place.'), 'icon' => 'heroicon-o-users'],
            ['class' => TransportManagement::class, 'label' => __('Transport management'), 'description' => __('Own and outsourced transport, trips and cost.'), 'icon' => 'heroicon-o-arrows-right-left'],
            ['class' => FuelPriceResource::class, 'label' => __('Fuel prices'), 'description' => __('Set fuel prices by type and effective date.'), 'icon' => 'heroicon-o-currency-dollar'],
            ['class' => GeofenceResource::class, 'label' => __('Map zones'), 'description' => __('Draw map zones the platform reacts to.'), 'icon' => 'heroicon-o-map-pin'],
        ]);
    }
}
