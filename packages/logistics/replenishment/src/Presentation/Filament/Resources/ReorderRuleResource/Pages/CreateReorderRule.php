<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Alta de una regla de punto de reorden. Genera el id (UUID v7) y normaliza el SKU a mayúsculas (igual que
 * las líneas de las órdenes) para que el único por (sku, node_id) no deje duplicados por diferencia de caja.
 */
final class CreateReorderRule extends CreateRecord
{
    protected static string $resource = ReorderRuleResource::class;

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['id'] = Uuid::generate()->value;
        $data['sku'] = strtoupper(trim((string) ($data['sku'] ?? '')));

        $origin = isset($data['origin_node_id']) ? trim((string) $data['origin_node_id']) : '';
        $data['origin_node_id'] = $origin !== '' ? $origin : null;

        return $data;
    }
}
