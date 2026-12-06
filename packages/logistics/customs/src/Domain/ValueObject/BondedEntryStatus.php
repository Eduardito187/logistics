<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una entrada en depósito transitorio aduanero.
 *
 * Camino: in_bond → nationalized (la mercadería se nacionaliza y cae como stock propio en el almacén
 * destino) o in_bond → cancelled (la entrada se anula). Ambos destinos son terminales. El enum solo
 * enumera los estados; las transiciones las decide el agregado BondedEntry.
 */
enum BondedEntryStatus: string
{
    use CaseInsensitiveEnum;

    /** En depósito: mercadería retenida bajo régimen transitorio, con un plazo límite que respetar. */
    case InBond = 'in_bond';

    /** Nacionalizada: se pagó el régimen de importación y la mercadería pasó a stock propio (terminal). */
    case Nationalized = 'nationalized';

    /** Anulada: la entrada se dio de baja sin nacionalizar (terminal). */
    case Cancelled = 'cancelled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::InBond => 'In bond',
            self::Nationalized => 'Nationalized',
            self::Cancelled => 'Cancelled',
        };
    }
}
