<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\PendingWorkCounts;
use BackedEnum;
use Logistics\Capacity\Presentation\Filament\Pages\DispatchCalendar;
use Logistics\Execution\Presentation\Filament\Pages\LastMileBoard;
use Logistics\Planning\Presentation\Filament\PlanResource;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource;
use Logistics\Shipments\Presentation\Filament\Resources\ShipmentResource;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource;

/**
 * Hub de sección «Dispatch»: la casa de la salida de mercadería y la última milla —tableros, línea de tiempo,
 * calendario, pipeline, planes, envíos, agenda, pendientes, servicio técnico, caja (COD) y mapas de la ruta— en
 * pocas tarjetas grandes. El tablero de última milla es la acción principal del día.
 *
 * NO lleva OfficeOnly a propósito: el despacho también lo operan roles de campo (los tableros y la línea de
 * tiempo no son OfficeOnly); cada tarjeta se filtra por su propio `canAccess()`. Solo presentación.
 */
final class DispatchHub extends SectionHubPage
{
    // Ícono de salida (par semántico con la bandeja de entrada de «Receiving & supply», arrow-down-tray):
    // acá la mercadería SALE. Libera el camión para «Fleet & people», que es el frente de vehículos.
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-up-tray';

    // Convención de orden (Ola 9): los hubs lideran su grupo con sort en la banda negativa [-14, -11]; los
    // cockpits/recursos quedan en 0+. El hub líder del grupo va en -14 y los siguientes suben de a uno por
    // orden de uso diario. En «Move goods», Despacho es el camino caliente del día → lidera el grupo.
    protected static ?int $navigationSort = -14;

    protected static string $routePath = '/dispatch-hub';

    public static function getNavigationLabel(): string
    {
        return __('Dispatch');
    }

    public function getTitle(): string
    {
        return __('Dispatch');
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    /** Señal viva en el menú (Ola 7): cuántas entregas están listas para salir hoy; 0 → sin badge. */
    public static function getNavigationBadge(): ?string
    {
        $count = PendingWorkCounts::dispatchReady();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return PendingWorkCounts::dispatchReady() > 0 ? 'primary' : null;
    }

    public function hubEyebrow(): string
    {
        return __('Dispatch');
    }

    public function hubTitle(): string
    {
        return __('What are you sending out?');
    }

    public function hubSubtitle(): string
    {
        return __('Boards, plans, shipments and last-mile tools — everything that gets goods out the door.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => LastMileBoard::class, 'label' => __('Last-mile board'), 'description' => __('What goes out today and how each delivery is doing.'), 'icon' => 'heroicon-o-truck', 'tone' => 'primary'],
            ['class' => DispatchTimeline::class, 'label' => __('Dispatch timeline'), 'description' => __('The day laid out hour by hour.'), 'icon' => 'heroicon-o-clock'],
            ['class' => DispatchCalendar::class, 'label' => __('Dispatch calendar'), 'description' => __('Delivery slots open by day and municipality.'), 'icon' => 'heroicon-o-calendar'],
            ['class' => ShipmentPipeline::class, 'label' => __('Shipment pipeline'), 'description' => __('Every shipment by stage, from ready to delivered.'), 'icon' => 'heroicon-o-queue-list'],
            ['class' => PlanResource::class, 'label' => __('Delivery plans'), 'description' => __('The daily route plans per vehicle.'), 'icon' => 'heroicon-o-map'],
            ['class' => ShipmentResource::class, 'label' => __('Shipments'), 'description' => __('Search and open any single shipment.'), 'icon' => 'heroicon-o-paper-airplane'],
            ['class' => Agenda::class, 'label' => __('Agenda'), 'description' => __('What is scheduled and when.'), 'icon' => 'heroicon-o-calendar-days'],
            ['class' => NeedsAttention::class, 'label' => __('Needs attention'), 'description' => __('Deliveries stuck or at risk right now.'), 'icon' => 'heroicon-o-exclamation-triangle'],
            ['class' => ServiceOrderResource::class, 'label' => __('Service orders'), 'description' => __('Install and after-sales service visits.'), 'icon' => 'heroicon-o-wrench-screwdriver'],
            ['class' => CashSessionResource::class, 'label' => __('Cash sessions'), 'description' => __('Cash collected on delivery (COD).'), 'icon' => 'heroicon-o-banknotes'],
            ['class' => CoverageMap::class, 'label' => __('Coverage map'), 'description' => __('Where we deliver, on the map.'), 'icon' => 'heroicon-o-map'],
            ['class' => NetworkGraph::class, 'label' => __('Network graph'), 'description' => __('How nodes and corridors connect.'), 'icon' => 'heroicon-o-share'],
        ]);
    }
}
