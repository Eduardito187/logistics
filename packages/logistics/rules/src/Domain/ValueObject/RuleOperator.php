<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Operador de la condición de una regla: cómo se compara el campo del payload del evento con el valor
 * declarado. Conjunto ACOTADO y simple (umbral/igualdad/presencia), suficiente para el primer corte.
 *
 * `Always` es la condición vacía: la regla matchea con solo dispararse su evento, sin mirar el payload.
 */
enum RuleOperator: string
{
    use CaseInsensitiveEnum;

    case Always = 'always';
    case Equals = 'equals';
    case NotEquals = 'not_equals';
    case GreaterThan = 'greater_than';
    case GreaterThanOrEqual = 'greater_than_or_equal';
    case LessThan = 'less_than';
    case LessThanOrEqual = 'less_than_or_equal';
    case Exists = 'exists';
    case NotExists = 'not_exists';

    /**
     * Texto en inglés para el admin y la API (regla de texto visible en inglés).
     */
    public function label(): string
    {
        return match ($this) {
            self::Always => 'Always (trigger only)',
            self::Equals => 'Equals',
            self::NotEquals => 'Does not equal',
            self::GreaterThan => 'Greater than',
            self::GreaterThanOrEqual => 'Greater than or equal',
            self::LessThan => 'Less than',
            self::LessThanOrEqual => 'Less than or equal',
            self::Exists => 'Field is present',
            self::NotExists => 'Field is absent',
        };
    }

    /**
     * Si el operador necesita un campo del payload. `Always` no lo necesita.
     */
    public function requiresField(): bool
    {
        return $this !== self::Always;
    }

    /**
     * Si el operador necesita un valor de comparación. Presencia/ausencia y `Always` no lo necesitan.
     */
    public function requiresValue(): bool
    {
        return match ($this) {
            self::Always, self::Exists, self::NotExists => false,
            default => true,
        };
    }
}
