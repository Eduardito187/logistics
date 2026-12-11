<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\BinLoad;

/**
 * Puerto de LECTURA de la carga de un bin para la invariante de capacidad (W-005/W-078): la capacidad
 * declarada del bin (geometría) y la carga ya ocupada, cruzando el inventario con las dimensiones del
 * catálogo. La implementación vive en Infrastructure y es TOLERANTE: un SKU sin dimensiones conocidas aporta
 * 0 a la carga (no se inventa un dato que no se tiene), igual que hace el slotting.
 */
interface BinCapacityReader
{
    public function loadFor(string $locationId): BinLoad;
}
