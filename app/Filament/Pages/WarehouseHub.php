<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\PendingWorkCounts;
use BackedEnum;
use Logistics\Inventory\Presentation\Filament\Pages\StockVelocityDashboard;
use Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource;
use Logistics\Warehouse\Presentation\Filament\Pages\CycleCount;
use Logistics\Warehouse\Presentation\Filament\Pages\PickingWorklist;
use Logistics\Warehouse\Presentation\Filament\Pages\PutAwayScan;
use Logistics\Warehouse\Presentation\Filament\Pages\WarehouseCockpit;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;

/**
 * Hub de sección «Warehouse»: la casa del trabajo de almacén. En vez de volcar diez ítems sueltos en el menú
 * (stock, ubicaciones, códigos, liquidaciones, conteos, put-away, 3D…), ofrece pocas tarjetas grandes hacia
 * cada tarea del almacén. El cockpit de almacén es la acción principal.
 *
 * NO lleva OfficeOnly a propósito: el almacén lo operan roles de campo (preparador, almacén), no solo oficina;
 * cada tarjeta se filtra por su propio `canAccess()`, así cada rol ve solo lo suyo. Solo presentación.
 */
final class WarehouseHub extends SectionHubPage
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-office-2';

    // Banda de hubs (Ola 9, ver DispatchHub): tercero del grupo «Move goods».
    protected static ?int $navigationSort = -12;

    protected static string $routePath = '/warehouse-hub';

    public static function getNavigationLabel(): string
    {
        return __('Warehouse');
    }

    public function getTitle(): string
    {
        return __('Warehouse');
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    /** Señal viva en el menú: señales de almacén que piden acción (reservas colgadas, sobre-capacidad,
     *  discrepancias de conteo). 0 → sin badge. */
    public static function getNavigationBadge(): ?string
    {
        $count = PendingWorkCounts::warehouseAttention();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return PendingWorkCounts::warehouseAttention() > 0 ? 'warning' : null;
    }

    public function hubEyebrow(): string
    {
        return __('Warehouse');
    }

    public function hubTitle(): string
    {
        return __('What do you need in the warehouse?');
    }

    public function hubSubtitle(): string
    {
        return __('Stock, locations, counts and put-away — each task on its own card.');
    }

    public function cards(): array
    {
        return $this->resolveTaskCards([
            ['class' => WarehouseCockpit::class, 'label' => __('Warehouse control'), 'description' => __('The live picture of the warehouse at a glance.'), 'icon' => 'heroicon-o-squares-2x2', 'tone' => 'primary'],
            ['class' => StockOnHandResource::class, 'label' => __('Stock on hand'), 'description' => __('How much of each product sits in each location.'), 'icon' => 'heroicon-o-cube'],
            ['class' => WarehouseLocationResource::class, 'label' => __('Locations'), 'description' => __('Aisles, racks and bins of the warehouse.'), 'icon' => 'heroicon-o-map-pin'],
            ['class' => ProductBarcodeResource::class, 'label' => __('Product barcodes'), 'description' => __('Barcodes tied to each product and SKU.'), 'icon' => 'heroicon-o-qr-code'],
            ['class' => WarehouseLiquidationResource::class, 'label' => __('Liquidations'), 'description' => __('Clear out damaged or slow-moving stock.'), 'icon' => 'heroicon-o-tag'],
            ['class' => CycleCount::class, 'label' => __('Cycle counts'), 'description' => __('Count stock bin by bin to keep it accurate.'), 'icon' => 'heroicon-o-clipboard-document-check'],
            ['class' => PutAwayScan::class, 'label' => __('Put-away scan'), 'description' => __('Scan received goods into their location.'), 'icon' => 'heroicon-o-inbox-arrow-down'],
            ['class' => PickingWorklist::class, 'label' => __('Picking worklist'), 'description' => __('Where to pick each product from, in FEFO order.'), 'icon' => 'heroicon-o-queue-list'],
            ['class' => StockVelocityDashboard::class, 'label' => __('Stock velocity'), 'description' => __('What moves fast and what sits still.'), 'icon' => 'heroicon-o-chart-bar'],
            ['class' => Warehouse3DTwin::class, 'label' => __('Warehouse 3D twin'), 'description' => __('Walk the warehouse in 3D with real contents.'), 'icon' => 'heroicon-o-cube-transparent'],
            ['class' => Truck3DLoad::class, 'label' => __('Truck 3D load'), 'description' => __('Plan how a truck is packed in 3D.'), 'icon' => 'heroicon-o-truck'],
        ]);
    }
}
