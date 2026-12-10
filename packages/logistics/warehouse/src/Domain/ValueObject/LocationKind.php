<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Tipo físico de una ubicación (OLA VI), que define cómo se construye y se dibuja en el gemelo 3D:
 *
 * - `Rack`    — estantería abierta alta, con baldas por nivel (lo típico de un CD).
 * - `Shelf`   — estante bajo abierto (mostrador/trastienda).
 * - `Cabinet` — armario cerrado (caja opaca; no se ve el contenido).
 *
 * Es un atributo PRESENTACIONAL: no altera inventario ni capacidad, solo la representación.
 */
enum LocationKind: string
{
    case Rack = 'rack';
    case Shelf = 'shelf';
    case Cabinet = 'cabinet';

    /**
     * Parseo tolerante (para importaciones manuales/Excel): ignora caja y espacios; acepta sinónimos
     * comunes en inglés y español. Cualquier valor desconocido o vacío cae a `Rack` (el tipo por defecto).
     */
    public static function fromLoose(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            'cabinet', 'armario', 'closet', 'locker' => self::Cabinet,
            'shelf', 'estante', 'repisa' => self::Shelf,
            default => self::Rack,
        };
    }
}
