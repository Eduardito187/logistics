<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;

/**
 * Vista de detalle de una entrada en depósito transitorio (cabecera + líneas + documentos aduaneros).
 */
final class ViewBondedEntry extends ViewRecord
{
    protected static string $resource = BondedEntryResource::class;

    public function getTitle(): string
    {
        $reference = $this->getRecord()->getAttribute('reference');

        return is_string($reference) && $reference !== '' ? $reference : 'Bonded entry';
    }
}
