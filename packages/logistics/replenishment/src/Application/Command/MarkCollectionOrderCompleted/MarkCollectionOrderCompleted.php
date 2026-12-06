<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de completar una orden de recojo (dispatched → completed).
 */
final readonly class MarkCollectionOrderCompleted implements Command
{
    public function __construct(
        public string $collectionOrderId,
    ) {}
}
