<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Estado de una ubicación: activa (recibe y entrega mercadería) o inactiva (fuera de uso, p. ej. en obra).
 */
enum LocationStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}
