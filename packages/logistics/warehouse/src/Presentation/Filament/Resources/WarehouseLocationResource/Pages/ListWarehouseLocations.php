<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource;

/**
 * Listado del maestro de ubicaciones. El alta abre el formulario de CreateWarehouseLocation (que despacha
 * el comando CreateLocation).
 */
final class ListWarehouseLocations extends ListRecords
{
    protected static string $resource = WarehouseLocationResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
