<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Persistence\Eloquent;

use Logistics\Notifications\Domain\Contract\DriftObservationRepository;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Implementación Eloquent del resumen de drift para el panel (B4). El registro es un upsert por (node_id,
 * drift_date): la reentrega del outbox y las corridas repetidas del barrido el mismo día actualizan la
 * misma fila. Las consultas recortan en SQL (limit/offset) para no traer todo a memoria.
 */
final class EloquentDriftObservationRepository implements DriftObservationRepository
{
    public function record(
        string $nodeId,
        int $discrepancies,
        int $checkedSkus,
        float $ratio,
        bool $actionable,
        string $detectedAt,
    ): void {
        $driftDate = $detectedAt !== '' ? substr($detectedAt, 0, 10) : gmdate('Y-m-d');

        $record = DriftObservationRecord::query()->firstOrNew([
            'node_id' => $nodeId,
            'drift_date' => $driftDate,
        ]);

        // El UUID v7 propio se fija solo al crear; en un update se conserva la identidad existente.
        if (!$record->exists) {
            $record->id = Uuid::generate()->value;
        }

        $record->discrepancies = $discrepancies;
        $record->checked_skus = $checkedSkus;
        $record->ratio = round(min(1.0, max(0.0, $ratio)), 5);
        $record->actionable = $actionable;
        $record->detected_at = $detectedAt !== '' ? $detectedAt : null;
        $record->save();
    }

    public function recent(int $limit = 100, int $offset = 0, bool $onlyActionable = false): array
    {
        $query = DriftObservationRecord::query()
            ->orderByDesc('drift_date')
            ->orderByDesc('detected_at');

        if ($onlyActionable) {
            $query->where('actionable', true);
        }

        $rows = $query
            ->limit(max(1, $limit))
            ->offset(max(0, $offset))
            ->get(['node_id', 'discrepancies', 'checked_skus', 'ratio', 'actionable', 'detected_at']);

        $observations = [];
        foreach ($rows as $row) {
            $observations[] = [
                'node_id' => (string) $row->node_id,
                'discrepancies' => (int) $row->discrepancies,
                'checked_skus' => (int) $row->checked_skus,
                'ratio' => (float) $row->ratio,
                'actionable' => (bool) $row->actionable,
                'detected_at' => $row->detected_at !== null ? (string) $row->detected_at : '',
            ];
        }

        return $observations;
    }

    public function count(bool $onlyActionable = false): int
    {
        $query = DriftObservationRecord::query();
        if ($onlyActionable) {
            $query->where('actionable', true);
        }

        return $query->count();
    }
}
