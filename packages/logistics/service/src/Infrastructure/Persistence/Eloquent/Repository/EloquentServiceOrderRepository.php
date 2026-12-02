<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Mapper\ServiceOrderMapper;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Implementación Eloquent del repositorio de órdenes de servicio. `save` es un upsert por id; el checklist
 * de evidencia se reemplaza en bloque (idempotente). Cada ítem lleva su propio UUID v7 (la orden es la raíz).
 */
final readonly class EloquentServiceOrderRepository implements ServiceOrderRepository
{
    public function __construct(
        private ServiceOrderMapper $mapper = new ServiceOrderMapper,
    ) {}

    public function nextIdentity(): ServiceOrderId
    {
        return ServiceOrderId::generate();
    }

    public function nextCode(): string
    {
        // Correlativo legible SVC-NNNNNN. Si choca (concurrencia/seed), se busca el siguiente libre.
        $next = ServiceOrderRecord::query()->count() + 1;
        do {
            $code = sprintf('SVC-%06d', $next);
            $taken = ServiceOrderRecord::query()->where('code', $code)->exists();
            $next++;
        } while ($taken);

        return $code;
    }

    public function save(ServiceOrder $order): void
    {
        $row = $this->mapper->toRow($order);
        $record = ServiceOrderRecord::query()->updateOrCreate(['id' => $row['id']], $row);

        // Reemplaza el checklist: se borra y se reinserta con UUID v7 propio.
        $record->checklist()->delete();
        foreach ($this->mapper->toChecklistRows($order) as $item) {
            $record->checklist()->create([
                'id' => Uuid::generate()->value,
                'label' => $item['label'],
                'passed' => $item['passed'],
                'note' => $item['note'],
            ]);
        }
    }

    public function findById(ServiceOrderId $id): ?ServiceOrder
    {
        $record = ServiceOrderRecord::query()->with('checklist')->find($id->toString());

        return $record instanceof ServiceOrderRecord ? $this->mapper->toDomain($record) : null;
    }

    public function listBy(
        ?string $technicianId = null,
        ?string $scheduledDate = null,
        ?string $status = null,
        ?int $limit = null,
        ?int $offset = null,
    ): array {
        // Orden determinista para la paginación: fecha agendada, luego created_at e id (UUID v7).
        $query = $this->filtered($technicianId, $scheduledDate, $status)
            ->with('checklist')
            ->orderBy('scheduled_date')
            ->orderBy('created_at')
            ->orderBy('id');

        if ($offset !== null) {
            $query->offset($offset);
        }
        $query->limit($limit ?? 1000);

        $records = $query->get();

        return array_values($records->map(fn (ServiceOrderRecord $record): ServiceOrder => $this->mapper->toDomain($record))->all());
    }

    public function countBy(
        ?string $technicianId = null,
        ?string $scheduledDate = null,
        ?string $status = null,
    ): int {
        return $this->filtered($technicianId, $scheduledDate, $status)->count();
    }

    /**
     * Query builder con los filtros comunes de listBy/countBy (sin orden, recorte ni eager load).
     *
     * @return Builder<ServiceOrderRecord>
     */
    private function filtered(?string $technicianId, ?string $scheduledDate, ?string $status): Builder
    {
        return ServiceOrderRecord::query()
            ->when($technicianId !== null, static function (Builder $query) use ($technicianId): void {
                $query->where('technician_id', $technicianId);
            })
            ->when($scheduledDate !== null, static function (Builder $query) use ($scheduledDate): void {
                $query->whereDate('scheduled_date', $scheduledDate);
            })
            ->when($status !== null, static function (Builder $query) use ($status): void {
                $query->where('status', $status);
            });
    }
}
