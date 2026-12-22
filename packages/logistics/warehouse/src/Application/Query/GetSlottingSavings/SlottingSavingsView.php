<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetSlottingSavings;

use Logistics\Warehouse\Domain\ValueObject\SlottingSavings;

/**
 * ReadModel del ahorro medido de auto-slotting de un nodo (B2). Primitivo puro: metros redondeados a un decimal
 * para pintarlos directo. Nunca expone UUIDs.
 */
final readonly class SlottingSavingsView
{
    public function __construct(
        public string $nodeId,
        public int $movesApplied,
        public int $unitsMoved,
        public float $metersSaved,
    ) {}

    public static function fromSavings(string $nodeId, SlottingSavings $savings): self
    {
        return new self(
            $nodeId,
            $savings->movesApplied,
            $savings->unitsMoved,
            round($savings->metersSaved, 1),
        );
    }

    /**
     * @return array{node_id: string, moves_applied: int, units_moved: int, meters_saved: float}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'moves_applied' => $this->movesApplied,
            'units_moved' => $this->unitsMoved,
            'meters_saved' => $this->metersSaved,
        ];
    }
}
