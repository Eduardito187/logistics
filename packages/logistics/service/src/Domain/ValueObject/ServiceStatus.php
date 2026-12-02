<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Shared\Domain\Enum\CaseInsensitiveEnum;

/**
 * Estado del ciclo de vida de una orden de servicio.
 *
 * El dominio decide las transiciones (ver ServiceOrder): nace agendada (`Scheduled`), el técnico llega al
 * sitio (`OnSite`), se resuelve con evidencia (`Resolved`), o se reprograma (`Rescheduled`) / cancela
 * (`Cancelled`). `Resolved` y `Cancelled` son terminales.
 */
enum ServiceStatus: string
{
    use CaseInsensitiveEnum;

    /** Agendada: con fecha y ventana, a la espera de la visita. */
    case Scheduled = 'scheduled';

    /** En sitio: el técnico llegó y está atendiendo la orden. */
    case OnSite = 'on_site';

    /** Resuelta: la visita terminó con evidencia (foto + checklist). Terminal. */
    case Resolved = 'resolved';

    /** Reprogramada: se movió la fecha/ventana; vuelve al flujo agendado. */
    case Rescheduled = 'rescheduled';

    /** Cancelada: la orden no se ejecuta. Terminal. */
    case Cancelled = 'cancelled';

    /**
     * Texto en inglés para el admin y la consola (regla 5 de CLAUDE.md).
     */
    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::OnSite => 'On site',
            self::Resolved => 'Resolved',
            self::Rescheduled => 'Rescheduled',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * ¿Es un estado terminal (sin más transiciones posibles)?
     */
    public function isTerminal(): bool
    {
        return $this === self::Resolved || $this === self::Cancelled;
    }
}
