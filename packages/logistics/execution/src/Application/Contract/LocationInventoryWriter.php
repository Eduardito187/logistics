<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Contract;

/**
 * Puerto de escritura del inventario por ubicación del WMS (contexto warehouse): al confirmar un pick se
 * descuenta la cantidad recogida de la ubicación (delta negativo, motivo 'pick'). La implementación despacha
 * el comando AdjustLocationInventory de warehouse por el CommandBus compartido.
 *
 * Tolerante: si warehouse no está disponible el picking no se bloquea (se reporta y sigue), para no trabar la
 * operación en terreno por el WMS.
 */
interface LocationInventoryWriter
{
    public function adjust(string $locationId, string $sku, int $delta, string $reason): void;
}
