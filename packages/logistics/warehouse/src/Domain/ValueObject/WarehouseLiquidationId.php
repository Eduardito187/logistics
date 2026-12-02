<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una liquidación de bodega. UUID v7 por dentro (ver AbstractId).
 */
final readonly class WarehouseLiquidationId extends AbstractId {}
