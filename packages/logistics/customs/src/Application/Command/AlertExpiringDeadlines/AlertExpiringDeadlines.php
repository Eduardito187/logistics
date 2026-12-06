<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\AlertExpiringDeadlines;

use Logistics\Shared\Application\Command\Command;

/**
 * Dispara el barrido de entradas en depósito transitorio cuyo plazo del régimen está por vencer /
 * vencido y, si hay alguna, emite el evento de alerta al outbox para que notificaciones avise al
 * supervisor.
 *
 * `referenceDate` (Y-m-d) permite fijar la fecha del barrido en tests; si es null, el handler usa hoy
 * (vía Clock). `days` permite forzar la ventana; si es null, se toma de config con respaldo por
 * constante del handler.
 */
final readonly class AlertExpiringDeadlines implements Command
{
    public function __construct(
        public ?string $referenceDate = null,
        public ?int $days = null,
    ) {}
}
