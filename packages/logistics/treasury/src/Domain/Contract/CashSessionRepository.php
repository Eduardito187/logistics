<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Contract;

use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;

/**
 * Puerto de persistencia de sesiones de caja (COD). La implementación vive en Infrastructure.
 */
interface CashSessionRepository
{
    public function nextIdentity(): CashSessionId;

    /**
     * Upsert de la sesión por id (la cabecera y sus cobros JSONB).
     */
    public function save(CashSession $session): void;

    public function findById(CashSessionId $id): ?CashSession;

    /**
     * Sesión ABIERTA del actor en la jornada dada (clave natural), o null. La usa el adaptador de entrada
     * para decidir si abre una caja nueva o acumula en la existente.
     */
    public function findOpenByActorAndDate(string $actorId, string $sessionDate): ?CashSession;

    /**
     * Lista sesiones con filtros opcionales por actor, fecha de jornada y/o estado.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<CashSession>
     */
    public function filter(?string $actorId, ?string $sessionDate, ?string $status, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta las sesiones que cumplen los MISMOS filtros que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $actorId, ?string $sessionDate, ?string $status): int;
}
