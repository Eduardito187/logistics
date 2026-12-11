<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationStatus;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\PickReservationMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehousePickReservationRecord;

/**
 * Implementación Eloquent del repositorio de reservas de picking (lado de escritura, W-002/W-088). `save` es
 * un upsert por id; los finders toman el lock pesimista dentro de una transacción.
 */
final readonly class EloquentPickReservationRepository implements PickReservationRepository
{
    public function __construct(
        private PickReservationMapper $mapper = new PickReservationMapper,
    ) {}

    public function nextIdentity(): PickReservationId
    {
        return PickReservationId::generate();
    }

    public function save(PickReservation $reservation): void
    {
        $row = $this->mapper->toRow($reservation);
        WarehousePickReservationRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findByPickRef(string $pickRef): ?PickReservation
    {
        $query = WarehousePickReservationRecord::query()->where('pick_ref', trim($pickRef));
        if ($query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $record = $query->first();

        return $record instanceof WarehousePickReservationRecord ? $this->mapper->toDomain($record) : null;
    }

    public function dueForExpiry(DateTimeImmutable $now, int $limit = 200): array
    {
        $query = WarehousePickReservationRecord::query()
            ->where('status', PickReservationStatus::Active->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now->format('Y-m-d H:i:sP'))
            ->orderBy('expires_at')
            ->limit(max(1, $limit));

        // Barrido en paralelo: varios workers toman lotes disjuntos sin pisarse ni duplicar (mismo idioma
        // que el pull del outbox: FOR UPDATE SKIP LOCKED).
        if ($query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->lock('for update skip locked');
        }

        $records = $query->get();

        $result = [];
        foreach ($records as $record) {
            $result[] = $this->mapper->toDomain($record);
        }

        return $result;
    }
}
