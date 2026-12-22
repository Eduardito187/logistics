<?php

declare(strict_types=1);

namespace Logistics\Outbox\Presentation\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use Logistics\Outbox\Application\Watchdog\RedriveStuckMessages;
use Logistics\Outbox\Application\Watchdog\RedriveStuckResult;
use Psr\Log\LoggerInterface;

/**
 * Watchdog de self-healing del outbox (B5). Detecta mensajes ATASCADOS —despachables, sin despachar y
 * con el lease vencido hace rato (un worker los leaseó y murió, o el backlog dejó de avanzar)— y, si el
 * flag `auto_redrive` está encendido, los RE-DISPONIBILIZA para que el pump los vuelva a drenar.
 *
 * Complementa a `outbox:health`, que solo ALARMA: el watchdog REMEDIA. Seguro por defecto: con el flag
 * apagado (default) SOLO detecta y alarma (exit != 0 si hay atascados), como un health check; con el
 * flag encendido re-disponibiliza y vuelve exit 0. Nunca borra, nunca toca estados terminales y respeta
 * `attempts`/backoff. Toma los candidatos con FOR UPDATE SKIP LOCKED, así que es seguro correrlo en
 * paralelo con el pump y cada pocos minutos.
 */
final class WatchdogOutboxCommand extends Command
{
    protected $signature = 'logistics:outbox:watchdog
        {--stuck-seconds= : Seconds a dispatchable message may stay past-due before it counts as stuck (defaults to config logistics-outbox.watchdog.stuck_after_seconds)}
        {--limit=1000 : Maximum number of stuck messages to redrive in this run}
        {--redrive : Force auto-redrive on for this run (overrides config logistics-outbox.watchdog.auto_redrive)}';

    protected $description = 'Detect stuck outbox messages (leased-then-abandoned / stalled) and, when auto_redrive is enabled, redrive them so the pump drains them again';

    public function handle(RedriveStuckMessages $watchdog, Repository $config, LoggerInterface $logger): int
    {
        $stuckOption = $this->option('stuck-seconds');
        $stuckAfterSeconds = $stuckOption === null
            ? (int) $config->get('logistics-outbox.watchdog.stuck_after_seconds', 900)
            : (int) $stuckOption;

        $limitOption = $this->option('limit');
        $limit = (int) ($limitOption ?? 1000);
        if ($limit < 1) {
            $this->error('--limit must be >= 1');

            return self::FAILURE;
        }

        // El --redrive fuerza el remedio para esta corrida; si no, manda el flag de config (default FALSE).
        $autoRedrive = (bool) $this->option('redrive')
            || (bool) $config->get('logistics-outbox.watchdog.auto_redrive', false);

        $result = $watchdog->handle($stuckAfterSeconds, $autoRedrive, $limit);

        return $this->report($result, $stuckAfterSeconds, $logger);
    }

    /**
     * Reporta el resultado por consola y log, y decide el exit code: alarma (exit != 0) cuando quedan
     * atascados sin remediar (modo solo-detección), como un health check; éxito cuando no hay atascados
     * o cuando el redrive los resolvió.
     */
    private function report(RedriveStuckResult $result, int $stuckAfterSeconds, LoggerInterface $logger): int
    {
        if ($result->detected === 0) {
            $this->info('Outbox watchdog: no stuck messages detected.');

            return self::SUCCESS;
        }

        if (!$result->autoRedrive) {
            // Solo detección (flag apagado): alarma como health, sin tocar nada.
            $message = sprintf(
                'Outbox watchdog: %d stuck message(s) detected (past-due > %ds); auto_redrive is OFF, nothing remediated.',
                $result->detected,
                $stuckAfterSeconds,
            );
            $this->error($message);
            $logger->error($message, [
                'detected' => $result->detected,
                'stuck_after_seconds' => $stuckAfterSeconds,
                'auto_redrive' => false,
            ]);

            return self::FAILURE;
        }

        // Remedio activo: re-disponibilizamos lo detectado.
        $message = sprintf(
            'Outbox watchdog: %d stuck message(s) detected; %d redriven (made available again).',
            $result->detected,
            $result->redriven,
        );
        $this->info($message);
        $logger->warning($message, [
            'detected' => $result->detected,
            'redriven' => $result->redriven,
            'stuck_after_seconds' => $stuckAfterSeconds,
            'auto_redrive' => true,
        ]);

        return self::SUCCESS;
    }
}
