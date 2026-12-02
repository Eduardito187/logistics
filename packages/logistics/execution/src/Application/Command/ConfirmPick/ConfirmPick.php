<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ConfirmPick;

use Logistics\Shared\Application\Command\Command;

/**
 * Confirma por escaneo que se recogió un bulto de la lista de picking. El bulto se identifica por su
 * ETIQUETA (`unitId`, ya resuelto a `shipment_unit.id` en el borde) o por el CÓDIGO DE BARRAS del producto
 * (`barcode`, que resuelve a un SKU y toma el primer bulto pendiente de ese SKU).
 *
 * Al confirmar, el handler descuenta el inventario de la ubicación del WMS (motivo 'pick') y cierra la lista
 * cuando se recoge el último bulto.
 */
final readonly class ConfirmPick implements Command
{
    public function __construct(
        public string $shipmentId,
        public ?string $unitId,
        public ?string $barcode,
        public string $occurredAt,
    ) {}
}
