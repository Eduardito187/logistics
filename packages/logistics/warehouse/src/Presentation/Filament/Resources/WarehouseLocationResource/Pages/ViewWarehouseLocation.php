<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;

/**
 * Vista de detalle (solo lectura) de una ubicación del maestro.
 */
final class ViewWarehouseLocation extends ViewRecord
{
    protected static string $resource = WarehouseLocationResource::class;
}
