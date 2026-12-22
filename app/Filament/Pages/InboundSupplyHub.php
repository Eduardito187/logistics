<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\PendingWorkCounts;
use BackedEnum;
use Logistics\Customs\Presentation\Filament\Pages\ImportsCockpit;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;
use Logistics\Inbound\Presentation\Filament\Pages\InboundBoard;
use Logistics\Inbound\Presentation\Filament\Pages\ReceivingCalendar;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Hub de sección «Receiving & supply»: todo lo que trae mercadería a la red —recepción, calendario de arribos,
 * compras, proveedores, reposición entre nodos e importaciones aduaneras— en pocas tarjetas grandes en vez de
 * ocho ítems sueltos. El tablero de recepción es la acción principal.
 *
 * Lleva OfficeOnly porque toda el área es de oficina (sus recursos ya usan OfficeOnly). Solo presentación.
 */
final class InboundSupplyHub extends SectionHubPage
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-down-tray';

    // Banda de hubs (Ola 9, ver DispatchHub): segundo del grupo «Move goods», debajo de Despacho.
    protected static ?int $navigationSort = -13;

    protected static string $routePath = '/inbound-supply';

    public static function getNavigationLabel(): string
    {
        return __('Receiving & supply');
    }

    public function getTitle(): string
    {
        return __('Receiving & supply');
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    /** Señal viva en el menú (Ola 7): cuántos envíos entrantes esperan recepción; 0 → sin badge. */
    public static function getNavigationBadge(): ?string
    {
        $count = PendingWorkCounts::incomingToReceive();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return PendingWorkCounts::incomingToReceive() > 0 ? 'warning' : null;
    }

    public function hubEyebrow(): string
    {
        return __('Receiving & supply');
    }

    public function hubTitle(): string
    {
        return __('What are you bringing in?');
    }

    public function hubSubtitle(): string
    {
        return __('Receiving, purchasing, resupply and imports — everything that stocks the network.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => InboundBoard::class, 'label' => __('Inbound board'), 'description' => __('Everything arriving right now and what to do with it.'), 'icon' => 'heroicon-o-inbox-arrow-down', 'tone' => 'primary'],
            ['class' => ReceivingCalendar::class, 'label' => __('Receiving calendar'), 'description' => __('When each delivery is expected to arrive.'), 'icon' => 'heroicon-o-calendar-days'],
            ['class' => PurchaseOrderResource::class, 'label' => __('Purchase orders'), 'description' => __('What we ordered from suppliers.'), 'icon' => 'heroicon-o-document-text'],
            ['class' => SupplierResource::class, 'label' => __('Suppliers'), 'description' => __('The vendors we buy from.'), 'icon' => 'heroicon-o-building-office'],
            ['class' => CollectionOrderResource::class, 'label' => __('Collection orders'), 'description' => __('Stock we pick up from a supplier or node.'), 'icon' => 'heroicon-o-arrow-path-rounded-square'],
            ['class' => SupplyOrderResource::class, 'label' => __('Supply orders'), 'description' => __('Moving stock between our own nodes.'), 'icon' => 'heroicon-o-arrows-right-left'],
            ['class' => BondedEntryResource::class, 'label' => __('Bonded entries'), 'description' => __('Goods held under customs until cleared.'), 'icon' => 'heroicon-o-lock-closed'],
            ['class' => ImportsCockpit::class, 'label' => __('Imports cockpit'), 'description' => __('Track imports through customs end to end.'), 'icon' => 'heroicon-o-globe-americas'],
            ['class' => DemandForecasts::class, 'label' => __('Demand forecasts'), 'description' => __('Expected demand per SKU and node, to plan resupply.'), 'icon' => 'heroicon-o-presentation-chart-line'],
        ]);
    }
}
