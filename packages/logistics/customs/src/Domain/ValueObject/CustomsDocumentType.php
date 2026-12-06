<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Tipo de documento aduanero que respalda una entrada en depósito transitorio (ley de importación de
 * Bolivia).
 *
 * `dui` = Declaración Única de Importación; `poliza` = póliza de importación; `manifiesto` = manifiesto
 * de carga; `other` = cualquier otro soporte documental.
 */
enum CustomsDocumentType: string
{
    use CaseInsensitiveEnum;

    /** Declaración Única de Importación (DUI). */
    case Dui = 'dui';

    /** Póliza de importación. */
    case Poliza = 'poliza';

    /** Manifiesto de carga. */
    case Manifiesto = 'manifiesto';

    /** Otro documento de respaldo. */
    case Other = 'other';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Dui => 'Import declaration (DUI)',
            self::Poliza => 'Import policy',
            self::Manifiesto => 'Cargo manifest',
            self::Other => 'Other',
        };
    }
}
