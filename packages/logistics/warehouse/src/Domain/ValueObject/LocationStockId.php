<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada del inventario de un SKU en una ubicación. UUID v7 por dentro (ver AbstractId).
 */
final readonly class LocationStockId extends AbstractId {}
