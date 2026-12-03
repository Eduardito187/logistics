<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\PutAwayScannedStock;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de ubicar (put-away) stock recién recibido en una ubicación destino, identificando el producto
 * por el CÓDIGO DE FÁBRICA escaneado (F10.1). La ubicación destino es explícita (escaneada/seleccionada): el
 * slotting automático (sugerencia de bin) es OLA VI.
 */
final readonly class PutAwayScannedStock implements Command
{
    public function __construct(
        public string $barcode,
        public string $nodeId,
        public string $locationId,
        public int $quantity,
        public ?string $reason = null,
    ) {}
}
