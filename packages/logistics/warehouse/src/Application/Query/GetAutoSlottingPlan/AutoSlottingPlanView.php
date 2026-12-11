<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetAutoSlottingPlan;

use Logistics\Warehouse\Domain\ValueObject\SlottingMove;

/**
 * ReadModel del plan de auto-slotting (AI-001): las sugerencias de movimiento ya listas para que el gemelo
 * 3D pinte el "antes/después" (origen y destino) y las liste. Primitivo puro: distancias redondeadas a un
 * decimal (metros) y codes legibles (nunca UUID visible para el usuario; el id va solo para `flyTo`).
 */
final readonly class AutoSlottingPlanView
{
    /**
     * @param list<SlottingMove> $moves
     */
    public function __construct(
        public string $nodeId,
        public array $moves,
    ) {}

    /**
     * @return array{node_id: string, count: int, moves: list<array{sku: string, product: string, rotation_class: string, from: array{location_id: string, code: string, path: string, distance_m: ?float}, to: array{location_id: string, code: string, path: string, distance_m: ?float}, gain_m: float, reason: string}>}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'count' => count($this->moves),
            'moves' => array_map(static fn (SlottingMove $move): array => [
                'sku' => $move->sku,
                'product' => $move->productLabel,
                'rotation_class' => $move->rotationClass,
                'from' => [
                    'location_id' => $move->fromLocationId,
                    'code' => $move->fromCode,
                    'path' => $move->fromPathLabel,
                    'distance_m' => $move->fromDistanceToExit === null ? null : round($move->fromDistanceToExit, 1),
                ],
                'to' => [
                    'location_id' => $move->toLocationId,
                    'code' => $move->toCode,
                    'path' => $move->toPathLabel,
                    'distance_m' => $move->toDistanceToExit === null ? null : round($move->toDistanceToExit, 1),
                ],
                'gain_m' => $move->gainScore,
                'reason' => $move->reason,
            ], $this->moves),
        ];
    }
}
