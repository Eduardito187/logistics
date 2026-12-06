<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource;

/**
 * Listado de proveedores en el admin.
 */
final class ListSuppliers extends ListRecords
{
    protected static string $resource = SupplierResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Register supplier')),
        ];
    }
}
