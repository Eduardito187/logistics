<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Resultado del planificador de carga 3D (TruckLoadPlanner) para UN camión en UN día: las cajas ya
 * UBICADAS dentro del cajón (con sus coordenadas), las que NO entraron (agrupadas por SKU con su motivo) y
 * los totales del contenido.
 *
 * `usedKg` es el peso total del contenido (todas las unidades), `usedM3` el volumen total de las unidades
 * CON medidas (en m³), y `volumeUtilization` la ocupación geométrica = volumen colocado / volumen interior
 * del cajón (0..1); es null si el cajón no tiene medidas (no hay geometría posible).
 *
 * Dato puro, inmutable; la Application lo traduce al ReadModel primitivo para la página 3D.
 */
final readonly class TruckLoadPlan
{
    /**
     * @param list<PackedBox> $placements cajas ubicadas, en ORDEN de carga (la primera se carga primero)
     * @param list<UnfitBox>  $unplaced   grupos de bultos que no entraron (overflow o sin medidas)
     */
    public function __construct(
        public array $placements,
        public array $unplaced,
        public float $usedKg,
        public float $usedM3,
        public ?float $volumeUtilization,
    ) {}

    /**
     * Un plan vacío pero válido (sin cajas): para cuando no hay plan del día o no hay contenido que ubicar.
     * Conserva la ocupación geométrica en 0 si el cajón tiene medidas, o null si no las tiene.
     */
    public static function empty(bool $hasCargoDimensions): self
    {
        return new self([], [], 0.0, 0.0, $hasCargoDimensions ? 0.0 : null);
    }

    /**
     * Cantidad total de unidades que no entraron (overflow + sin medidas).
     */
    public function unplacedUnits(): int
    {
        $total = 0;
        foreach ($this->unplaced as $group) {
            $total += $group->quantity;
        }

        return $total;
    }

    /**
     * Cantidad de unidades que no entraron por un motivo dado (overflow | no_dimensions).
     */
    public function unplacedUnitsByReason(string $reason): int
    {
        $total = 0;
        foreach ($this->unplaced as $group) {
            if ($group->reason === $reason) {
                $total += $group->quantity;
            }
        }

        return $total;
    }

    /**
     * ¿Entró TODO lo que se intentó cargar? (sin cajas no colocadas).
     */
    public function fitsAll(): bool
    {
        return $this->unplaced === [];
    }
}
