<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Service;

use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Service\BinCapacityGuard;

/**
 * Orquesta la invariante de capacidad del bin (W-005/W-078) al sumar stock: reúne la carga actual y la
 * capacidad del bin (puerto de lectura) y las dimensiones unitarias del SKU que entra (perfil del catálogo,
 * el MISMO que usa el slotting), calcula el incremento de peso/volumen y delega la comprobación en la
 * política de dominio `BinCapacityGuard`.
 *
 * Es deliberadamente TOLERANTE: si el bin no declara capacidad o el SKU no tiene dimensiones conocidas, no
 * bloquea (consistente con el slotting). Así sólo frena los sobre-llenados reales y no rompe el flujo actual
 * de los bins sin geometría cargada.
 */
final readonly class BinCapacityChecker
{
    public function __construct(
        private BinCapacityReader $reader,
        private SkuProfileProvider $profiles,
        private BinCapacityGuard $guard,
    ) {}

    /**
     * Verifica que ubicar/sumar `$quantity` unidades del SKU en la ubicación no exceda su capacidad. Aborta
     * con `WarehouseException` (RFC 7807 422) si la excede. No hace nada si la cantidad no es positiva.
     */
    public function assertCanAdd(string $locationId, string $sku, int $quantity, ?string $nodeId = null): void
    {
        if ($quantity <= 0) {
            return;
        }

        $load = $this->reader->loadFor($locationId);
        if (!$load->hasDeclaredCapacity()) {
            // El bin no declara capacidad: nada que hacer cumplir (retrocompatible).
            return;
        }

        $profile = $this->profiles->profileFor($sku, $nodeId);
        $addedWeightKg = $profile->unitWeightKg !== null ? $profile->unitWeightKg * $quantity : null;
        $addedVolumeM3 = $profile->unitVolumeM3 !== null ? $profile->unitVolumeM3 * $quantity : null;

        $this->guard->assertFits($load, $addedWeightKg, $addedVolumeM3);
    }
}
