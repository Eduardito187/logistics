<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource;

/**
 * Vista de detalle de una orden de abastecimiento (cabecera + líneas con nombre + SKU).
 */
final class ViewSupplyOrder extends ViewRecord
{
    protected static string $resource = SupplyOrderResource::class;

    public function getTitle(): string
    {
        $reference = $this->getRecord()->getAttribute('reference');

        return is_string($reference) && $reference !== '' ? $reference : 'Supply order';
    }
}
