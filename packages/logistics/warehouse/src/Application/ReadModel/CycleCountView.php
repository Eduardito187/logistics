<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Un conteo cíclico en forma primitiva (historial de auditoría). Lleva la cantidad del sistema, la contada y
 * su diferencia, además del código legible de la ubicación para la vista.
 */
final readonly class CycleCountView
{
    public function __construct(
        public string $id,
        public string $nodeId,
        public string $locationId,
        public string $locationCode,
        public string $sku,
        public int $systemQuantity,
        public int $countedQuantity,
        public int $delta,
        public ?string $countedBy,
        public string $countedAt,
    ) {}

    /**
     * @param array{id: string, node_id: string, location_id: string, code: ?string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['node_id'],
            $row['location_id'],
            $row['code'] ?? '',
            $row['sku'],
            $row['system_quantity'],
            $row['counted_quantity'],
            $row['delta'],
            $row['counted_by'],
            $row['counted_at'],
        );
    }

    /**
     * @return array{id: string, node_id: string, location_id: string, location_code: string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'node_id' => $this->nodeId,
            'location_id' => $this->locationId,
            'location_code' => $this->locationCode,
            'sku' => $this->sku,
            'system_quantity' => $this->systemQuantity,
            'counted_quantity' => $this->countedQuantity,
            'delta' => $this->delta,
            'counted_by' => $this->countedBy,
            'counted_at' => $this->countedAt,
        ];
    }
}
