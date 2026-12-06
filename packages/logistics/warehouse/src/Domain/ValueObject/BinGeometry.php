<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Geometría espacial de un bin (OLA VI, F11.1): su posición (x, y, z) dentro de la envolvente del nodo y su
 * tamaño (ancho w, fondo d, alto h), todo en METROS, más una capacidad opcional (peso y volumen máximos).
 *
 * PHP puro, inmutable (`final readonly`). La alimenta el visor 3D del admin para pintar cada ubicación y el
 * slotting (F11.3) para medir distancias a la salida y capacidad restante. Todos los valores son
 * no-negativos; el tamaño debe ser positivo (un bin con lado 0 no ocupa espacio y no es ubicable).
 */
final readonly class BinGeometry
{
    private function __construct(
        public float $x,
        public float $y,
        public float $z,
        public float $w,
        public float $d,
        public float $h,
        public ?float $maxWeightKg,
        public ?float $maxVolumeM3,
    ) {}

    /**
     * Construye la geometría validando rangos. Posición no-negativa; tamaño estrictamente positivo; la
     * capacidad, si se indica, positiva.
     */
    public static function of(
        float $x,
        float $y,
        float $z,
        float $w,
        float $d,
        float $h,
        ?float $maxWeightKg = null,
        ?float $maxVolumeM3 = null,
    ): self {
        return new self(
            self::nonNegative($x, 'posición x'),
            self::nonNegative($y, 'posición y'),
            self::nonNegative($z, 'posición z'),
            self::positive($w, 'ancho (w)'),
            self::positive($d, 'fondo (d)'),
            self::positive($h, 'alto (h)'),
            self::optionalPositive($maxWeightKg, 'peso máximo (kg)'),
            self::optionalPositive($maxVolumeM3, 'volumen máximo (m³)'),
        );
    }

    /**
     * Volumen geométrico del bin en m³ (w × d × h, con los lados ya en metros).
     */
    public function containsVolumeM3(): float
    {
        return $this->w * $this->d * $this->h;
    }

    public function equals(self $other): bool
    {
        return $this->x === $other->x
            && $this->y === $other->y
            && $this->z === $other->z
            && $this->w === $other->w
            && $this->d === $other->d
            && $this->h === $other->h
            && $this->maxWeightKg === $other->maxWeightKg
            && $this->maxVolumeM3 === $other->maxVolumeM3;
    }

    private static function nonNegative(float $value, string $label): float
    {
        if (!is_finite($value) || $value < 0.0) {
            throw WarehouseException::because("La {$label} del bin no puede ser negativa.");
        }

        return $value;
    }

    private static function positive(float $value, string $label): float
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw WarehouseException::because("El {$label} del bin debe ser mayor a 0.");
        }

        return $value;
    }

    private static function optionalPositive(?float $value, string $label): ?float
    {
        if ($value === null) {
            return null;
        }

        return self::positive($value, $label);
    }
}
