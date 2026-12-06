<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\SetPickups;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reemplazar los puntos de recojo de una orden (solo en borrador).
 */
final readonly class SetPickups implements Command
{
    /**
     * @param list<array{node_id: string, lat?: float|int|string|null, lng?: float|int|string|null, address?: ?string}> $pickups
     */
    public function __construct(
        public string $collectionOrderId,
        public array $pickups,
    ) {}
}
