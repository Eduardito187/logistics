<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource;

/**
 * Vista de detalle de una orden de compra (cabecera + líneas con nombre + SKU, recibido y pendiente).
 */
final class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    public function getTitle(): string
    {
        $number = $this->getRecord()->getAttribute('number');

        return is_string($number) && $number !== '' ? $number : 'Purchase order';
    }
}
