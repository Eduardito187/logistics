<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Carga de un bin para la invariante de capacidad (W-005/W-078): su capacidad declarada (peso y volumen
 * máximos, opcionales) y la carga ACTUAL ya ocupada (peso y volumen derivados del inventario × dimensiones
 * del catálogo). PHP puro e inmutable. Si un lado de la capacidad no está declarado, es null y no restringe.
 */
final readonly class BinLoad
{
    public function __construct(
        public ?float $maxWeightKg,
        public ?float $maxVolumeM3,
        public float $usedWeightKg,
        public float $usedVolumeM3,
    ) {}

    /**
     * ¿El bin declara alguna capacidad (peso o volumen)? Si no, la invariante no aplica (retrocompatible: los
     * bins sin capacidad cargada siguen aceptando stock como hasta hoy).
     */
    public function hasDeclaredCapacity(): bool
    {
        return $this->maxWeightKg !== null || $this->maxVolumeM3 !== null;
    }
}
