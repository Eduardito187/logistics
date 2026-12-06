<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RecordCycleCount;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de registrar un conteo cíclico (lectura física) de un SKU en una ubicación (F10.2): la cantidad
 * contada frente a la del sistema. Si hay diferencia, reconcilia el inventario; siempre deja traza del
 * conteo (auditoría), aunque no haya diferencia.
 */
final readonly class RecordCycleCount implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $countedQuantity,
        public ?string $countedBy = null,
    ) {}
}
