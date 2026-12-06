<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una orden de recojo multi-origen. Por dentro es un UUID v7 (ver AbstractId).
 *
 * OJO: el UUID NO es el número visible de la orden; el correlativo humano (`COL-000123`) es una referencia
 * aparte que custodia el repositorio y nunca se reemplaza por este id en la UI.
 */
final readonly class CollectionOrderId extends AbstractId {}
