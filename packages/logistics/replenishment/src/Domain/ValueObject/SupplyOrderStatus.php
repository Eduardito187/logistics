<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una orden de abastecimiento/reposición (CD↔tienda, tienda↔tienda).
 *
 * Camino: draft → approved → in_transit → received (terminal); o draft|approved → cancelled (terminal).
 * El enum solo enumera los estados; las transiciones las decide el agregado SupplyOrder.
 */
enum SupplyOrderStatus: string
{
    use CaseInsensitiveEnum;

    /** Borrador: se está armando, aún se pueden editar las líneas. */
    case Draft = 'draft';

    /** Aprobada: autorizada para moverse; emite el evento PIN que crea el envío Transfer. */
    case Approved = 'approved';

    /** En tránsito: la mercadería va en camino del origen al destino. */
    case InTransit = 'in_transit';

    /** Recibida: la mercadería llegó al destino (terminal). */
    case Received = 'received';

    /** Anulada: la orden se dio de baja sin recibir (terminal). */
    case Cancelled = 'cancelled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Approved => 'Approved',
            self::InTransit => 'In transit',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }
}
