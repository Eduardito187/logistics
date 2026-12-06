<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\SetCod;

use Logistics\Shared\Application\Command\Command;

/**
 * Fija o edita el COBRO CONTRA ENTREGA (COD) de un envío, o de TODOS los envíos hermanos de una orden.
 *
 * Identifica el objetivo por `shipmentId` (un envío concreto) o por `orderReference` (todos los envíos de
 * la orden multishipping); exactamente uno de los dos. El monto va EN CENTAVOS: null deja de ser
 * contra-entrega. La moneda por defecto es 'BOB'.
 */
final readonly class SetCod implements Command
{
    public function __construct(
        public ?string $shipmentId = null,
        public ?string $orderReference = null,
        public ?int $codAmountCents = null,
        public string $codCurrency = 'BOB',
    ) {}
}
