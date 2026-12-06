<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Prioridad operativa de un producto (F3 catálogo): marca los productos "calientes" (hot) que concentran
 * la demanda, para priorizarlos aguas abajo (preparación, reposición, planificación). El resto es normal.
 *
 * No bloquea nada: es una señal, no una regla. Backing value string estable (lo consume el outbox).
 */
enum ProductPriority: string
{
    use CaseInsensitiveEnum;

    case Hot = 'hot';
    case Normal = 'normal';

    /** Prioridad por defecto de un producto nuevo. */
    public static function default(): self
    {
        return self::Normal;
    }

    /** Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md). */
    public function label(): string
    {
        return match ($this) {
            self::Hot => 'Hot',
            self::Normal => 'Normal',
        };
    }
}
