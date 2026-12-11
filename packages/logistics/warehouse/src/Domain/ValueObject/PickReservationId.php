<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una reserva de picking identificable (W-002/W-088). UUID v7 por dentro (ver AbstractId).
 */
final readonly class PickReservationId extends AbstractId {}
