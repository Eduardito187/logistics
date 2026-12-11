<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\SimulateAisleCongestion;

use Logistics\Warehouse\Domain\ValueObject\AisleCongestionEstimate;

/**
 * ReadModel de la simulación de congestión (AI-003): la estimación por pasillo y la del muelle, lista para
 * colorear pasillos en el gemelo/mapa. Siempre marcada como estimación (`estimate: true`). Primitivo puro.
 */
final readonly class AisleCongestionView
{
    /**
     * @param list<AisleCongestionEstimate> $aisles
     * @param list<AisleCongestionEstimate> $dock
     */
    public function __construct(
        public string $nodeId,
        public array $aisles,
        public array $dock,
    ) {}

    /**
     * @return array{node_id: string, estimate: true, aisles: list<array{aisle: string, window: string, pick_load: float, capacity: int, congestion_index: float, level: string}>, dock: list<array{aisle: string, window: string, pick_load: float, capacity: int, congestion_index: float, level: string}>}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'estimate' => true,
            'aisles' => array_map($this->row(...), $this->aisles),
            'dock' => array_map($this->row(...), $this->dock),
        ];
    }

    /**
     * Fila primitiva de una estimación.
     *
     * @return array{aisle: string, window: string, pick_load: float, capacity: int, congestion_index: float, level: string}
     */
    private function row(AisleCongestionEstimate $estimate): array
    {
        return [
            'aisle' => $estimate->aisle,
            'window' => $estimate->window,
            'pick_load' => $estimate->pickLoad,
            'capacity' => $estimate->capacity,
            'congestion_index' => $estimate->congestionIndex,
            'level' => $estimate->level,
        ];
    }
}
