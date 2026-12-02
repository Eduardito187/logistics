<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource;

/**
 * Vista de detalle (solo lectura) de una liquidación de bodega: su cabecera y los reingresos consumidos.
 */
final class ViewWarehouseLiquidation extends ViewRecord
{
    protected static string $resource = WarehouseLiquidationResource::class;
}
