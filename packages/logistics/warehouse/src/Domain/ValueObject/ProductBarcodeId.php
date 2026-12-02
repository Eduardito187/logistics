<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada del mapeo código de barras → SKU. UUID v7 por dentro (ver AbstractId).
 */
final readonly class ProductBarcodeId extends AbstractId {}
