<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Widgets\Widget;
use Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource;
use Logistics\Inventory\Presentation\Filament\Widgets\StockSummaryStats;

/**
 * Listado de stock on-hand por lote en el admin. Sin acción de alta: el stock entra por los comandos de
 * dominio / la recepción de inbound, no por CRUD.
 *
 * Cabecera: tiles de resumen (SKUs, on-hand, disponible, valor) por el QueryBus (GetInventorySummary).
 */
final class ListStockOnHand extends ListRecords
{
    protected static string $resource = StockOnHandResource::class;

    /**
     * @return array<int, class-string<Widget>>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            StockSummaryStats::class,
        ];
    }
}
