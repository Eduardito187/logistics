<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;

/**
 * Puerto de persistencia del historial de conteos cíclicos (lado de ESCRITURA). Append-only: cada conteo es
 * una fila nueva (nunca se edita un conteo pasado). La implementación vive en Infrastructure.
 */
interface CycleCountRepository
{
    public function nextIdentity(): CycleCountId;

    /**
     * Persiste un conteo cíclico (alta; el historial no se edita).
     */
    public function save(CycleCount $cycleCount): void;

    public function findById(CycleCountId $id): ?CycleCount;
}
