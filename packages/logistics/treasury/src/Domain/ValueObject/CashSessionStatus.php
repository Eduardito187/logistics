<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una sesión de caja (COD por jornada).
 *
 * Camino: open (acumula cobros del actor durante el día) → reconciled (la oficina declara el efectivo
 * contado y se calcula la diferencia contra lo cobrado; terminal). El enum solo enumera los estados; la
 * transición la decide el agregado CashSession.
 */
enum CashSessionStatus: string
{
    use CaseInsensitiveEnum;

    /** Abierta: la caja acumula los cobros del actor en la jornada. */
    case Open = 'open';

    /** Conciliada: la oficina declaró el efectivo contado y quedó la diferencia (terminal). */
    case Reconciled = 'reconciled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Reconciled => 'Reconciled',
        };
    }
}
