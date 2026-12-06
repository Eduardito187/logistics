<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Perfil de un SKU para el slotting (OLA VI, F11.3): su prioridad operativa (caliente/normal), la clase de
 * velocidad ABC opcional (A/B/C) y las medidas unitarias opcionales (volumen y peso). Todo opcional salvo la
 * prioridad: si el catálogo/inventario no tiene datos, el perfil degrada a Normal, sin clase ni medidas.
 *
 * PHP puro, inmutable (`final readonly`). No depende de enums de otros contextos: la prioridad viaja como
 * string estable ('hot' | 'normal') y la clase como 'A' | 'B' | 'C'.
 */
final readonly class SkuProfile
{
    public const PRIORITY_HOT = 'hot';

    public const PRIORITY_NORMAL = 'normal';

    private function __construct(
        public string $priority,
        public ?string $velocityClass,
        public ?float $unitVolumeM3,
        public ?float $unitWeightKg,
    ) {}

    public static function of(
        string $priority = self::PRIORITY_NORMAL,
        ?string $velocityClass = null,
        ?float $unitVolumeM3 = null,
        ?float $unitWeightKg = null,
    ): self {
        $priority = strtolower(trim($priority)) === self::PRIORITY_HOT ? self::PRIORITY_HOT : self::PRIORITY_NORMAL;

        $class = $velocityClass !== null ? strtoupper(trim($velocityClass)) : null;
        if ($class !== 'A' && $class !== 'B' && $class !== 'C') {
            $class = null;
        }

        return new self(
            $priority,
            $class,
            $unitVolumeM3 !== null && $unitVolumeM3 > 0.0 ? $unitVolumeM3 : null,
            $unitWeightKg !== null && $unitWeightKg > 0.0 ? $unitWeightKg : null,
        );
    }

    /** Perfil degradado por defecto: sin datos, prioridad normal. */
    public static function normal(): self
    {
        return new self(self::PRIORITY_NORMAL, null, null, null);
    }

    public function isHot(): bool
    {
        return $this->priority === self::PRIORITY_HOT;
    }

    /**
     * ¿Es un SKU de alta prioridad para la cercanía a la salida? Caliente o clase A de rotación (F3).
     */
    public function isFastMoving(): bool
    {
        return $this->isHot() || $this->velocityClass === 'A';
    }
}
