<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource;

/**
 * Listado de liquidaciones de bodega. La creación abre el modal de «Create liquidation» (que despacha el
 * comando CreateWarehouseLiquidation).
 */
final class ListWarehouseLiquidations extends ListRecords
{
    protected static string $resource = WarehouseLiquidationResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            WarehouseLiquidationResource::createLiquidationAction(),
        ];
    }
}
