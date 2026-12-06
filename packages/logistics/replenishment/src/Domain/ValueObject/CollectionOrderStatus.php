<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una orden de recojo multi-origen (N orígenes → 1 nodo de consolidación).
 *
 * Camino: draft → dispatched → completed (terminal); o draft|dispatched → cancelled (terminal). El enum
 * solo enumera los estados; las transiciones las decide el agregado CollectionOrder.
 */
enum CollectionOrderStatus: string
{
    use CaseInsensitiveEnum;

    /** Borrador: se está armando, aún se pueden editar los puntos de recojo. */
    case Draft = 'draft';

    /** Despachada: se asignó vehículo y fecha; emite el evento PIN que arma la ruta de recojo. */
    case Dispatched = 'dispatched';

    /** Completada: se recogió en todos los orígenes y se consolidó (terminal). */
    case Completed = 'completed';

    /** Anulada: la orden se dio de baja sin completar (terminal). */
    case Cancelled = 'cancelled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Dispatched => 'Dispatched',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
