<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Console;

use Illuminate\Console\Command;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlines;
use Logistics\Customs\Application\Command\AlertExpiringDeadlines\AlertExpiringDeadlinesHandler;

/**
 * Barrido programado de plazos del régimen transitorio por vencer / vencidos. Lo corre el scheduler
 * (ver routes/console.php) o se invoca a mano. No hace I/O por sí mismo: delega en el handler, que emite
 * la alerta al outbox. Imprime el resumen de la corrida para poder monitorearlo.
 */
final class AlertExpiringDeadlinesCommand extends Command
{
    protected $signature = 'logistics:customs:deadline-alerts';

    protected $description = 'Scan bonded-warehouse entries for upcoming/expired regime deadlines and alert the supervisor via the outbox';

    public function handle(AlertExpiringDeadlinesHandler $handler): int
    {
        // La ventana es configurable por `customs.deadline_alert_days`; el helper config() vive aquí
        // (Presentation), no en el handler (Application, PHP puro). Si no está, el handler usa su default.
        $configured = config('customs.deadline_alert_days');
        $days = is_numeric($configured) ? (int) $configured : null;

        $handler->handle(new AlertExpiringDeadlines(days: $days));

        $this->info(sprintf(
            'Customs deadline scan finished: %d in window (%d expired, %d expiring); alert %s.',
            $handler->lastTotal(),
            $handler->lastExpired(),
            $handler->lastExpiring(),
            $handler->lastEmitted() ? 'emitted' : 'skipped (nothing to report)',
        ));

        return self::SUCCESS;
    }
}
