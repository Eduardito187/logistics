<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una ubicación de almacén. Por dentro es un UUID v7 (ver AbstractId): ordenable en el
 * tiempo, lo que mantiene compactos los índices aun con millones de ubicaciones repartidas entre nodos.
 */
final readonly class WarehouseLocationId extends AbstractId {}
