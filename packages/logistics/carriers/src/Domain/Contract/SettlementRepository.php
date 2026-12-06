<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Contract;

use Logistics\Carriers\Domain\Model\Settlement;
use Logistics\Carriers\Domain\ValueObject\SettlementId;

/**
 * Puerto de persistencia de liquidaciones de transportistas. La implementación vive en Infrastructure.
 */
interface SettlementRepository
{
    public function nextIdentity(): SettlementId;

    public function save(Settlement $settlement): void;

    public function findById(SettlementId $id): ?Settlement;

    /**
     * Liquidación ABIERTA (no pagada) de un transportista para un período `YYYY-MM`, o null si no hay.
     *
     * Sirve para acumular el COD cobrado por el tercerizado en la liquidación vigente del período. Si hay
     * varias abiertas (p. ej. distintos corredores), devuelve una de forma determinista (por id).
     */
    public function findOpenByCarrierPeriod(string $carrierId, string $period): ?Settlement;

    /**
     * Lista liquidaciones, con filtros opcionales por transportista, por estado y por rango de período.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar.
     * `$periodFrom`/`$periodTo` son meses `YYYY-MM` inclusivos (null = sin cota).
     *
     * @return list<Settlement>
     */
    public function list(
        ?string $carrierId = null,
        ?string $status = null,
        ?int $limit = null,
        ?int $offset = null,
        ?string $periodFrom = null,
        ?string $periodTo = null,
    ): array;

    /**
     * Cuenta las liquidaciones que cumplen los MISMOS filtros que `list`, para el total de la paginación.
     */
    public function countBy(
        ?string $carrierId = null,
        ?string $status = null,
        ?string $periodFrom = null,
        ?string $periodTo = null,
    ): int;
}
