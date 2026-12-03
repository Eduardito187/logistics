<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\CancelBondedEntry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de anular una entrada en depósito transitorio (sin nacionalizar), con un motivo.
 */
final readonly class CancelBondedEntry implements Command
{
    public function __construct(
        public string $bondedEntryId,
        public string $reason,
    ) {}
}
