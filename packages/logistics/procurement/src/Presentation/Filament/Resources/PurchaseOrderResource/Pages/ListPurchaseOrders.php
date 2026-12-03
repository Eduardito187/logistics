<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource;

/**
 * Listado de órdenes de compra en el admin.
 */
final class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Create purchase order')),
        ];
    }
}
