<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una orden de abastecimiento/reposición. Por dentro es un UUID v7 (ver AbstractId).
 *
 * OJO: el UUID NO es el número visible de la orden; el correlativo humano (`REP-000123`) es una referencia
 * aparte que custodia el repositorio y nunca se reemplaza por este id en la UI.
 */
final readonly class SupplyOrderId extends AbstractId {}
