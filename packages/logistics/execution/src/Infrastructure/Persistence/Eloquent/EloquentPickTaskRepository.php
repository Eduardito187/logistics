<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\ConnectionResolverInterface;
use Logistics\Execution\Domain\Contract\PickTaskRepository;
use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickTaskId;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Implementación Eloquent del repositorio de listas de picking.
 *
 * save() es un upsert transaccional: reescribe la fila de la lista (estado, cierre) y upserta cada renglón
 * por su clave natural (lista + bulto), de modo que marcar un bulto recogido (picked_at) se refleje sin
 * duplicar. El índice único (pick_task_id, unit_id) respalda que haya un renglón por bulto.
 */
final class EloquentPickTaskRepository implements PickTaskRepository
{
    public function __construct(
        private readonly PickTaskMapper $mapper,
        private readonly ConnectionResolverInterface $connections,
    ) {}

    public function nextIdentity(): PickTaskId
    {
        return PickTaskId::generate();
    }

    public function save(PickTask $task): void
    {
        $this->connections->connection()->transaction(function () use ($task): void {
            PickTaskRecord::query()->updateOrCreate(
                ['id' => $task->id()->toString()],
                $this->mapper->toTaskRow($task),
            );

            foreach ($task->lines() as $line) {
                // firstOrNew + id solo al crear: así marcar un bulto recogido (picked_at) actualiza la fila
                // existente sin pisar su id (updateOrCreate reescribiría el id con uno nuevo).
                $record = PickLineRecord::query()->firstOrNew([
                    'pick_task_id' => $task->id()->toString(),
                    'unit_id' => $line->unitId,
                ]);
                if (!$record->exists) {
                    $record->id = Uuid::generate()->value;
                }
                $record->fill($this->mapper->toLineRow($task, $line));
                if ($record->isDirty()) {
                    $record->save();
                }
            }
        });
    }

    public function findByShipmentId(string $shipmentId): ?PickTask
    {
        $record = PickTaskRecord::query()
            ->with('lines')
            ->where('shipment_id', $shipmentId)
            ->first();

        return $record === null ? null : $this->mapper->toDomain($record);
    }
}
