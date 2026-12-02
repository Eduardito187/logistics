<?php

declare(strict_types=1);

namespace Logistics\Capacity\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identificador tipado de un turno de servicio (ServiceShift).
 *
 * Hereda generate/fromString/fromUuid/equals de AbstractId; existe solo para que el type system
 * distinga el id de un turno del de cualquier otro agregado. Por dentro es un UUID v7.
 */
final readonly class ServiceShiftId extends AbstractId {}
