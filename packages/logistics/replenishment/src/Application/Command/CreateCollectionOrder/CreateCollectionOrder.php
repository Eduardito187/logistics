<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CreateCollectionOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de crear una orden de recojo multi-origen (nace en borrador).
 */
final readonly class CreateCollectionOrder implements Command
{
    /**
     * @param list<array{node_id: string, lat?: float|int|string|null, lng?: float|int|string|null, address?: ?string}> $pickups
     */
    public function __construct(
        public array $pickups,
        public string $consolidationNodeId,
    ) {}
}
