<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Contract;

use Logistics\Carriers\Domain\Model\Carrier;
use Logistics\Carriers\Domain\ValueObject\CarrierId;

/**
 * Puerto de persistencia de transportistas. La implementación vive en Infrastructure.
 */
interface CarrierRepository
{
    public function nextIdentity(): CarrierId;

    public function save(Carrier $carrier): void;

    public function findById(CarrierId $id): ?Carrier;

    /**
     * @return list<Carrier>
     */
    public function all(): array;

    /**
     * Lista transportistas con filtro opcional por estado, ordenados por nombre.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<Carrier>
     */
    public function filter(?string $status, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta los transportistas que cumplen el MISMO filtro que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $status): int;
}
