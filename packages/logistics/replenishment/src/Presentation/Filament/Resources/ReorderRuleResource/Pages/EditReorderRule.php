<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource;

/**
 * Edición de una regla de punto de reorden. Normaliza el SKU a mayúsculas y vacía el origen a null.
 */
final class EditReorderRule extends EditRecord
{
    protected static string $resource = ReorderRuleResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['sku'] = strtoupper(trim((string) ($data['sku'] ?? '')));

        $origin = isset($data['origin_node_id']) ? trim((string) $data['origin_node_id']) : '';
        $data['origin_node_id'] = $origin !== '' ? $origin : null;

        return $data;
    }
}
