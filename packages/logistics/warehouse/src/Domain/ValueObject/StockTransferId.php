<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una transferencia de stock entre ubicaciones (W-004/W-089). UUID v7 (ver AbstractId).
 */
final readonly class StockTransferId extends AbstractId {}
