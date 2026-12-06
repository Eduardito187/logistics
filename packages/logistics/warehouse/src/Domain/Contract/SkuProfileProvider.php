<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\SkuProfile;

/**
 * Puerto cross-context del slotting (OLA VI, F11.3): resuelve el perfil de un SKU (prioridad, clase de
 * velocidad y medidas unitarias) a partir del catálogo/inventario. La implementación vive en Infrastructure
 * y degrada a un perfil Normal sin datos cuando el SKU no tiene información (nunca bloquea el slotting).
 *
 * El `nodeId` opcional acota la clase de rotación al almacén donde se ubica (la rotación puede variar por
 * nodo); null la calcula sobre todos los almacenes.
 */
interface SkuProfileProvider
{
    public function profileFor(string $sku, ?string $nodeId = null): SkuProfile;
}
