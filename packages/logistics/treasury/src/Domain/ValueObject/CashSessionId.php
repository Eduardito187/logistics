<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una sesión de caja (caja por actor y día). Por dentro es un UUID v7 (ver
 * AbstractId).
 *
 * OJO: el UUID NO se muestra en el admin; la caja se identifica por el actor (nombre legible) y la fecha
 * de la jornada.
 */
final readonly class CashSessionId extends AbstractId {}
