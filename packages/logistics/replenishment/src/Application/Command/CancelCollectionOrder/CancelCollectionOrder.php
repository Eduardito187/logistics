<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CancelCollectionOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de anular una orden de recojo (draft|dispatched → cancelled), con un motivo.
 */
final readonly class CancelCollectionOrder implements Command
{
    public function __construct(
        public string $collectionOrderId,
        public string $reason,
    ) {}
}
