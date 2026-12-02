<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\DeactivateLocation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de poner una ubicación fuera de uso.
 */
final readonly class DeactivateLocation implements Command
{
    public function __construct(
        public string $locationId,
    ) {}
}
