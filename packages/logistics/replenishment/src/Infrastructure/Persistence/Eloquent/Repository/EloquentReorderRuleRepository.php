<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Collection;
use Logistics\Replenishment\Domain\Contract\ReorderRuleRepository;
use Logistics\Replenishment\Domain\Exception\ReplenishmentException;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\ReorderRuleRecord;

/**
 * Implementación Eloquent de la lectura de reglas de punto de reorden. Solo lee las activas; cada fila se
 * reconstituye como VO {@see ReorderRule} y, si no forma una regla válida, se OMITE (una fila mala no debe
 * tumbar la corrida nocturna completa).
 */
final readonly class EloquentReorderRuleRepository implements ReorderRuleRepository
{
    public function activeRules(?string $nodeId = null): array
    {
        $query = ReorderRuleRecord::query()->where('active', true);
        if ($nodeId !== null && $nodeId !== '') {
            $query->where('node_id', $nodeId);
        }

        return $this->mapMany($query->orderBy('sku')->get());
    }

    /**
     * @param  Collection<int, ReorderRuleRecord> $records
     * @return list<ReorderRule>
     */
    private function mapMany(Collection $records): array
    {
        $rules = [];
        foreach ($records as $record) {
            try {
                $rules[] = ReorderRule::of(
                    $record->sku,
                    $record->node_id,
                    $record->reorder_point,
                    $record->reorder_up_to,
                    $record->origin_node_id,
                    $record->active,
                );
            } catch (ReplenishmentException) {
                // Fila inconsistente (p. ej. objetivo ≤ punto): se omite sin tumbar la corrida.
                continue;
            }
        }

        return $rules;
    }
}
