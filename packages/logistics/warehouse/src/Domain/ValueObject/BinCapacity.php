<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Capacidad opcional de un bin para el generador de grilla: peso (kg) y volumen (m³) máximos. Cualquiera de
 * los dos puede faltar; el que venga debe ser positivo. Agrupa ambos en un value object para no inflar la
 * firma de {@see GridArrangement}. PHP puro, inmutable.
 */
final readonly class BinCapacity
{
    public function __construct(
        public ?float $maxWeightKg = null,
        public ?float $maxVolumeM3 = null,
    ) {
        self::assertOptionalPositive($maxWeightKg, 'peso máximo (kg)');
        self::assertOptionalPositive($maxVolumeM3, 'volumen máximo (m³)');
    }

    private static function assertOptionalPositive(?float $value, string $label): void
    {
        if ($value !== null && (!is_finite($value) || $value <= 0.0)) {
            throw WarehouseException::because("El {$label} debe ser mayor a 0.");
        }
    }
}
