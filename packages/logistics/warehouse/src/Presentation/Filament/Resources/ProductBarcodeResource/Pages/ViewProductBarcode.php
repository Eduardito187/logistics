<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource;

/**
 * Vista de detalle (solo lectura) de un mapeo código de barras → SKU.
 */
final class ViewProductBarcode extends ViewRecord
{
    protected static string $resource = ProductBarcodeResource::class;
}
