<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una entrada en depósito transitorio aduanero (I-008: máquina de estados
 * realista, ya no 3 estados planos).
 *
 * Camino feliz (importación):
 *   in_transit → arrived → in_bond → declaration_presented → assessed (aforo) → taxes_paid →
 *   [partially_nationalized ⟲] → nationalized
 *
 * Una entrada nace `in_bond` (retrocompatible: así la abre el reactor de recepción y así lo esperan los
 * flujos existentes); los estados previos (`in_transit`/`arrived`) quedan disponibles para modelar tránsito
 * y arribo cuando el negocio los informe. Estados TERMINALES: `nationalized`, `cancelled`, `abandoned`
 * (I-009: abandono por vencimiento de plazo). Las transiciones válidas las decide el agregado con
 * {@see self::canTransitionTo()}; el enum solo las declara.
 */
enum BondedEntryStatus: string
{
    use CaseInsensitiveEnum;

    /** En tránsito internacional hacia la aduana de ingreso. */
    case InTransit = 'in_transit';

    /** Arribada al recinto aduanero, pendiente de ingreso a depósito. */
    case Arrived = 'arrived';

    /** En depósito: mercadería retenida bajo régimen transitorio, con un plazo límite que respetar. */
    case InBond = 'in_bond';

    /** DUI presentada: se registró la Declaración Única de Importación ante la aduana. */
    case DeclarationPresented = 'declaration_presented';

    /** Aforo: la aduana revisó/valoró la declaración. */
    case Assessed = 'assessed';

    /** Tributos pagados: liquidados y cancelados los tributos de importación. */
    case TaxesPaid = 'taxes_paid';

    /** Parcialmente nacionalizada: parte de las líneas/cantidades ya pasó a stock; queda saldo (I-015). */
    case PartiallyNationalized = 'partially_nationalized';

    /** Nacionalizada: la mercadería pasó íntegra a stock propio (terminal). */
    case Nationalized = 'nationalized';

    /** Anulada: la entrada se dio de baja sin nacionalizar (terminal). */
    case Cancelled = 'cancelled';

    /** Abandonada: venció el plazo del régimen sin nacionalizar; cae a abandono aduanero (terminal, I-009). */
    case Abandoned = 'abandoned';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::InTransit => 'In transit',
            self::Arrived => 'Arrived',
            self::InBond => 'In bond',
            self::DeclarationPresented => 'Declaration presented',
            self::Assessed => 'Assessed',
            self::TaxesPaid => 'Taxes paid',
            self::PartiallyNationalized => 'Partially nationalized',
            self::Nationalized => 'Nationalized',
            self::Cancelled => 'Cancelled',
            self::Abandoned => 'Abandoned',
        };
    }

    /**
     * ¿Es un estado TERMINAL (no admite más transiciones)?
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Nationalized, self::Cancelled, self::Abandoned => true,
            default => false,
        };
    }

    /**
     * ¿La entrada sigue ABIERTA (puede avanzar en el trámite, nacionalizar, anularse o abandonarse)?
     */
    public function isOpen(): bool
    {
        return !$this->isTerminal();
    }

    /**
     * Transiciones válidas explícitas (I-008). La clave es el estado origen; el valor, los destinos permitidos.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::InTransit => [self::Arrived, self::InBond, self::Cancelled],
            self::Arrived => [self::InBond, self::Cancelled],
            self::InBond => [
                self::DeclarationPresented,
                self::PartiallyNationalized,
                self::Nationalized,
                self::Cancelled,
                self::Abandoned,
            ],
            self::DeclarationPresented => [
                self::Assessed,
                self::PartiallyNationalized,
                self::Nationalized,
                self::Cancelled,
                self::Abandoned,
            ],
            self::Assessed => [
                self::TaxesPaid,
                self::PartiallyNationalized,
                self::Nationalized,
                self::Cancelled,
                self::Abandoned,
            ],
            self::TaxesPaid => [
                self::PartiallyNationalized,
                self::Nationalized,
                self::Cancelled,
                self::Abandoned,
            ],
            self::PartiallyNationalized => [
                self::PartiallyNationalized,
                self::Nationalized,
                self::Abandoned,
            ],
            self::Nationalized, self::Cancelled, self::Abandoned => [],
        };
    }

    /**
     * ¿Es válida la transición de este estado a `$target`?
     */
    public function canTransitionTo(self $target): bool
    {
        foreach ($this->allowedTransitions() as $allowed) {
            if ($allowed === $target) {
                return true;
            }
        }

        return false;
    }
}
