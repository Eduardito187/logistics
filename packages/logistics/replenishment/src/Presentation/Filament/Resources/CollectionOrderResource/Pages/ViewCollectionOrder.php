<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource;

/**
 * Vista de detalle de una orden de recojo multi-origen (cabecera + puntos de recojo).
 */
final class ViewCollectionOrder extends ViewRecord
{
    protected static string $resource = CollectionOrderResource::class;

    public function getTitle(): string
    {
        $reference = $this->getRecord()->getAttribute('reference');

        return is_string($reference) && $reference !== '' ? $reference : 'Collection order';
    }
}
