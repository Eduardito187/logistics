<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ActivateLocation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reactivar una ubicación que estaba fuera de uso.
 */
final readonly class ActivateLocation implements Command
{
    public function __construct(
        public string $locationId,
    ) {}
}
