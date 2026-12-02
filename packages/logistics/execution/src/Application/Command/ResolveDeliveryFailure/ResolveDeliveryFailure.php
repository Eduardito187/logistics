<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ResolveDeliveryFailure;

use Logistics\Shared\Application\Command\Command;

/**
 * Resuelve la salida de una entrega fallida: qué pasa con el envío después del fallo.
 *
 * - RESCHEDULED: se reprograma para `targetDate` (reutiliza la infraestructura de reprogramación).
 * - RETRY_TODAY: se reintenta en la misma jornada (el chofer vuelve o se reasigna).
 * - RETURN_TO_WAREHOUSE: el envío regresa al almacén para reingreso a stock.
 *
 * Lo invoca el chofer, supervisor o admin tras el fallo. La resolución se persiste en la entrega
 * y emite `execution.delivery_failure_resolved` para que tracking/shipments/notifications reaccionen.
 */
final readonly class ResolveDeliveryFailure implements Command
{
    public function __construct(
        public string $shipmentId,
        public string $resolution,
        public ?string $targetDate = null,
        public ?string $resolvedBy = null,
    ) {}
}
