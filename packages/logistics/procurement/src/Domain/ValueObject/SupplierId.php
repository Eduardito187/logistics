<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de un proveedor. Por dentro es un UUID v7 (ver AbstractId).
 */
final readonly class SupplierId extends AbstractId {}
