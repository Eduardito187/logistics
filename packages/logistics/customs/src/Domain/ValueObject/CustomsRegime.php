<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Régimen aduanero bajo el que ingresa la mercadería (ley de aduanas de Bolivia, I-004). Determina el
 * PLAZO del trámite y las reglas aplicables. El plazo exacto por régimen es una DECISIÓN DE NEGOCIO del
 * dueño: aquí va un default sensato por caso ({@see self::defaultDeadlineDays()}), pero la Application lo
 * resuelve desde `logistics-customs.regimes` (config/env), de modo que las tasas/plazos queden fuera del
 * código y afinables por entorno.
 */
enum CustomsRegime: string
{
    use CaseInsensitiveEnum;

    /** Importación a consumo (nacionalización directa; sin plazo de depósito propiamente dicho). */
    case ImportForConsumption = 'import_for_consumption';

    /** Admisión temporal (ATA / internación temporal, con reexportación en plazo). */
    case TemporaryAdmission = 'temporary_admission';

    /** Depósito de aduana (mercadería en depósito transitorio bajo control aduanero). */
    case BondedWarehouse = 'bonded_warehouse';

    /** Reexportación (salida de mercadería previamente ingresada). */
    case Reexportation = 'reexportation';

    /** RITEX (Régimen de Internación Temporal para Exportación). */
    case Ritex = 'ritex';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::ImportForConsumption => 'Import for consumption',
            self::TemporaryAdmission => 'Temporary admission',
            self::BondedWarehouse => 'Bonded warehouse',
            self::Reexportation => 'Re-exportation',
            self::Ritex => 'RITEX (temporary import for export)',
        };
    }

    /**
     * Plazo por DEFECTO del régimen, en días (fallback de dominio si la config no lo define). DECISIÓN DE
     * NEGOCIO: confirmar con el dueño los plazos reales por régimen (dependen del tipo de depósito/autorización).
     */
    public function defaultDeadlineDays(): int
    {
        return match ($this) {
            self::ImportForConsumption => 60,
            self::TemporaryAdmission => 360,
            self::BondedWarehouse => 60,
            self::Reexportation => 90,
            self::Ritex => 360,
        };
    }
}
