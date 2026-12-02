<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RecordValuedReentry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de registrar el reingreso valorizado de un activo devuelto/reparado a un nodo de bodega. El
 * factor NO viaja en el comando: lo resuelve el handler desde el catálogo configurable según la condición
 * (así el valor ajustado se deriva de la configuración vigente, no de quien dispara el comando).
 *
 * `baseValueCents` es el valor base de la línea en centavos enteros (nunca float). `sourceType`/
 * `sourceReference` identifican el origen (p. ej. `service_order` + id de la orden) y dan idempotencia.
 */
final readonly class RecordValuedReentry implements Command
{
    public function __construct(
        public string $nodeId,
        public string $sku,
        public int $quantity,
        public string $conditionCode,
        public int $baseValueCents,
        public string $sourceType,
        public string $sourceReference,
        public string $currency = 'BOB',
    ) {}
}
