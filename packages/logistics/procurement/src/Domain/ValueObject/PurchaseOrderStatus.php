<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una orden de compra.
 *
 * Camino feliz: draft → approved → (partially_received) → received → closed. Desde draft/approved sin
 * recepción se puede cancelar. El enum solo enumera los estados; las transiciones las decide PurchaseOrder.
 */
enum PurchaseOrderStatus: string
{
    use CaseInsensitiveEnum;

    /** Borrador: líneas editables, todavía no aprobada. */
    case Draft = 'draft';

    /** Aprobada: lista para recibir mercadería; las líneas ya no se editan. */
    case Approved = 'approved';

    /** Recibida en parte: al menos una línea recibió cantidad, pero no todas están completas. */
    case PartiallyReceived = 'partially_received';

    /** Recibida: todas las líneas alcanzaron la cantidad ordenada. */
    case Received = 'received';

    /** Cerrada: recepción dada por terminada (no admite más movimientos). */
    case Closed = 'closed';

    /** Cancelada: anulada antes de recibir nada. */
    case Cancelled = 'cancelled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Approved => 'Approved',
            self::PartiallyReceived => 'Partially received',
            self::Received => 'Received',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }
}
