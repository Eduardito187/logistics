<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource;

/**
 * Listado de reglas de punto de reorden en el admin.
 */
final class ListReorderRules extends ListRecords
{
    protected static string $resource = ReorderRuleResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Create reorder rule')),
        ];
    }
}
