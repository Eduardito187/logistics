<?php

declare(strict_types=1);

namespace Logistics\Capacity\Presentation\Filament\Configuration;

use Logistics\Capacity\Domain\ValueObject\ShiftScope;

/**
 * Catálogo de turnos de TRANSPORTADORAS (tercerizado) por municipio, en la pantalla «Configuration».
 */
final class CarrierShiftsSection extends ServiceShiftsSection
{
    public static function slug(): string
    {
        return 'capacity-carrier-shifts';
    }

    public static function label(): string
    {
        return 'Carrier shifts';
    }

    public static function sort(): int
    {
        return 20;
    }

    protected static function scope(): ShiftScope
    {
        return ShiftScope::Carrier;
    }
}
