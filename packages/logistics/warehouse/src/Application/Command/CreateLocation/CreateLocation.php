<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\CreateLocation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de dar de alta una ubicación de almacén en un nodo, con su código legible y su ruta física.
 */
final readonly class CreateLocation implements Command
{
    public function __construct(
        public string $nodeId,
        public string $code,
        public string $zone,
        public ?string $aisle = null,
        public ?string $rack = null,
        public ?string $bin = null,
    ) {}
}
