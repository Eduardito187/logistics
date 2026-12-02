<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de un reingreso valorizado a bodega. UUID v7 por dentro (ver AbstractId).
 */
final readonly class ValuedReentryId extends AbstractId {}
