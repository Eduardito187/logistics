<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\PartiallyNationalizeBondedEntry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de nacionalizar PARTE de las líneas/cantidades de una entrada (I-015/I-016): cada decisión
 * acepta (crea stock) y, opcionalmente, rechaza (merma/rechazo aduanero) una cantidad de un SKU. Puede
 * repetirse hasta agotar el saldo; al agotarlo, la entrada queda nacionalizada.
 */
final readonly class PartiallyNationalizeBondedEntry implements Command
{
    /**
     * @param list<array{sku: string, accepted?: int, rejected?: int}> $decisions
     */
    public function __construct(
        public string $bondedEntryId,
        public array $decisions,
        public ?string $warehouseIdOverride = null,
        // Actor auditado (I-035): sale del token en Presentation, nunca del body.
        public ?string $actorUserId = null,
        public ?string $actorDeviceId = null,
    ) {}
}
