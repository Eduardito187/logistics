<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource;

/**
 * Listado de órdenes de recojo multi-origen en el admin.
 */
final class ListCollectionOrders extends ListRecords
{
    protected static string $resource = CollectionOrderResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Create collection order')),
        ];
    }
}
