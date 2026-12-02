<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource;

/**
 * Listado de mapeos código de barras → SKU. El alta abre CreateProductBarcode (que despacha el comando
 * RegisterProductBarcode).
 */
final class ListProductBarcodes extends ListRecords
{
    protected static string $resource = ProductBarcodeResource::class;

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
