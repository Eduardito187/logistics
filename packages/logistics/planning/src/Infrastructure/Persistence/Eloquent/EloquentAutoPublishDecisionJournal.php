<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Persistence\Eloquent;

use Logistics\Planning\Application\Contract\AutoPublishDecisionJournal;
use Logistics\Planning\Application\ReadModel\AutoPublishDecisionEntry;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Implementación Eloquent de la BITÁCORA de auto-publicación (B1): upsert por (plan_id, plan_date), de modo
 * que re-evaluar el mismo plan el mismo día reemplaza la foto en vez de duplicar (idempotente, en línea con
 * el comando de auto-publish, que es idempotente por día).
 */
final class EloquentAutoPublishDecisionJournal implements AutoPublishDecisionJournal
{
    public function record(AutoPublishDecisionEntry $entry): void
    {
        $record = AutoPublishDecisionRecord::query()->firstOrNew([
            'plan_id' => $entry->planId,
            'plan_date' => $entry->planDate,
        ]);

        // El id (UUID v7) solo se asigna al crear; en un reemplazo la clave primaria no se toca.
        if (!$record->exists) {
            $record->id = Uuid::generate()->value;
        }

        $record->fill([
            'vehicle_id' => $entry->vehicleId !== '' ? $entry->vehicleId : null,
            'published' => $entry->published,
            'confidence' => $entry->confidence,
            'min_confidence' => $entry->minConfidence,
            'components' => $entry->components,
            'reasons' => array_values($entry->reasons),
            'decided_at' => $entry->decidedAt->format(DATE_ATOM),
        ]);

        $record->save();
    }
}
