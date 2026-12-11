<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseAnomalies;

use Logistics\Warehouse\Domain\ValueObject\WarehouseAnomaly;

/**
 * ReadModel de anomalías (AI-002): lista plana lista para que el cliente pinte cada bin y muestre el motivo
 * en lenguaje natural. Primitivo puro; `code` es el identificador legible (el UUID va solo para resaltar).
 */
final readonly class WarehouseAnomaliesView
{
    /**
     * @param list<WarehouseAnomaly> $anomalies
     */
    public function __construct(
        public string $nodeId,
        public array $anomalies,
    ) {}

    /**
     * @return array{node_id: string, count: int, anomalies: list<array{location_id: string, code: string, zone: string, aisle: ?string, type: string, severity: string, reason: string}>}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'count' => count($this->anomalies),
            'anomalies' => array_map(static fn (WarehouseAnomaly $anomaly): array => [
                'location_id' => $anomaly->locationId,
                'code' => $anomaly->code,
                'zone' => $anomaly->zone,
                'aisle' => $anomaly->aisle,
                'type' => $anomaly->type,
                'severity' => $anomaly->severity,
                'reason' => $anomaly->reason,
            ], $this->anomalies),
        ];
    }
}
