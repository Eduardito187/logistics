<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Persistence\Eloquent;

use DateTimeImmutable;
use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickLine;
use Logistics\Execution\Domain\ValueObject\PickStatus;
use Logistics\Execution\Domain\ValueObject\PickTaskId;

/**
 * Traduce entre el agregado PickTask (con sus renglones) y sus filas Eloquent. Toda la conversión a/desde
 * primitivos vive acá: ni el dominio ni el repositorio conocen la forma de las tablas.
 */
final class PickTaskMapper
{
    /**
     * @return array<string, mixed>
     */
    public function toTaskRow(PickTask $task): array
    {
        return [
            'id' => $task->id()->toString(),
            'shipment_id' => $task->shipmentId(),
            'node_id' => $task->nodeId() === '' ? null : $task->nodeId(),
            'status' => $task->status()->value,
            'opened_at' => $task->openedAt()->format(DATE_ATOM),
            'closed_at' => $task->closedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * Valores de la fila de un renglón (sin id: el repositorio hace el upsert por lista+bulto).
     *
     * @return array<string, mixed>
     */
    public function toLineRow(PickTask $task, PickLine $line): array
    {
        return [
            'pick_task_id' => $task->id()->toString(),
            'unit_id' => $line->unitId,
            'sku' => $line->sku,
            'product_name' => $line->productName,
            'location_id' => $line->locationId,
            'location_code' => $line->locationCode,
            'quantity' => $line->quantity,
            'picked_at' => $line->pickedAt?->format(DATE_ATOM),
        ];
    }

    public function toDomain(PickTaskRecord $record): PickTask
    {
        $lines = [];
        foreach ($record->lines as $lineRecord) {
            $lines[] = PickLine::of(
                $lineRecord->unit_id,
                $lineRecord->sku,
                $lineRecord->product_name,
                $lineRecord->location_id,
                $lineRecord->location_code,
                $lineRecord->quantity,
                $lineRecord->picked_at !== null ? new DateTimeImmutable($lineRecord->picked_at) : null,
            );
        }

        return PickTask::reconstitute(
            PickTaskId::fromString($record->id),
            $record->shipment_id,
            $record->node_id ?? '',
            PickStatus::fromLoose($record->status),
            $lines,
            new DateTimeImmutable($record->opened_at),
            $record->closed_at !== null ? new DateTimeImmutable($record->closed_at) : null,
        );
    }
}
