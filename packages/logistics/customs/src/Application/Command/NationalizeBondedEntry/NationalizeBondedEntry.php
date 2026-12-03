<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\NationalizeBondedEntry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de nacionalizar la mercadería de una entrada en depósito (pasa a stock propio en el almacén
 * destino). `warehouseIdOverride` permite caer en un almacén distinto al destino declarado.
 */
final readonly class NationalizeBondedEntry implements Command
{
    public function __construct(
        public string $bondedEntryId,
        public ?string $warehouseIdOverride = null,
    ) {}
}
