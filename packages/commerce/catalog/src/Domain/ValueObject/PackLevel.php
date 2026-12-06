<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Nivel de empaque al que corresponde un código de barras (F4.1):
 *
 * - each: unidad suelta de venta/consumo.
 * - inner: paquete intermedio (inner pack) que agrupa varias unidades.
 * - case: caja/embalaje de despacho (master case).
 *
 * Un mismo producto puede tener un GTIN por nivel (p. ej. unidad + caja). Backing value string estable
 * (lo consume el warehouse por el outbox).
 */
enum PackLevel: string
{
    use CaseInsensitiveEnum;

    case Each = 'each';
    case Inner = 'inner';
    case Case = 'case';

    /** Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md). */
    public function label(): string
    {
        return match ($this) {
            self::Each => 'Each',
            self::Inner => 'Inner pack',
            self::Case => 'Case',
        };
    }
}
