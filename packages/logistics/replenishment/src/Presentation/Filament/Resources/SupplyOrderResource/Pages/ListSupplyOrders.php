<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource;

/**
 * Listado de órdenes de abastecimiento/reposición en el admin.
 */
final class ListSupplyOrders extends ListRecords
{
    protected static string $resource = SupplyOrderResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Create supply order')),
        ];
    }
}
