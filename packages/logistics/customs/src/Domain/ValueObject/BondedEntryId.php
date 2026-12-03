<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una entrada en depósito transitorio aduanero. Por dentro es un UUID v7 (ver
 * AbstractId).
 *
 * OJO: el UUID NO es el número visible de la entrada; el correlativo humano (`BOND-000123`) es una
 * referencia aparte que custodia el repositorio y nunca se reemplaza por este id en la UI.
 */
final readonly class BondedEntryId extends AbstractId {}
