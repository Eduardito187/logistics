<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;

/**
 * Listado de entradas en depósito transitorio en el admin.
 */
final class ListBondedEntries extends ListRecords
{
    protected static string $resource = BondedEntryResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Register bonded entry')),
        ];
    }
}
