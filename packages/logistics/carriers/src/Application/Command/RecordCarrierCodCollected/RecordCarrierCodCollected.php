<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\RecordCarrierCodCollected;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de registrar un COD (contra entrega) cobrado por el transportista contra su liquidación del
 * período. Es informativo/para netear: no toca lo adeudado declarado. Idempotente por `deliveryId`.
 *
 * `corridorFrom`/`corridorTo` solo se usan si hay que ABRIR una liquidación pendiente del período (cuando
 * aún no existe una abierta); pueden venir vacíos si el corredor no se pudo resolver.
 */
final readonly class RecordCarrierCodCollected implements Command
{
    public function __construct(
        public string $carrierId,
        public string $period,
        public string $deliveryId,
        public int $amountCents,
        public string $currency,
        public string $corridorFrom = '',
        public string $corridorTo = '',
    ) {}
}
