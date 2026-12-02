<?php

declare(strict_types=1);

namespace Logistics\Capacity\Presentation\Filament\Configuration;

use Logistics\Capacity\Domain\ValueObject\ShiftScope;

/**
 * Catálogo de turnos de ENTREGA (flota propia) por municipio, en la pantalla «Configuration».
 */
final class DeliveryShiftsSection extends ServiceShiftsSection
{
    public static function slug(): string
    {
        return 'capacity-delivery-shifts';
    }

    public static function label(): string
    {
        return 'Delivery shifts';
    }

    public static function sort(): int
    {
        return 10;
    }

    protected static function scope(): ShiftScope
    {
        return ShiftScope::Delivery;
    }
}
