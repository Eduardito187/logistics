<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Console;

use Illuminate\Console\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Telemetry\Application\Command\RebuildHourlySpeed\RebuildHourlySpeed;

/**
 * Repuebla la velocidad-por-hora (`speed_by_hour`) del histórico de calles desde los pings crudos, para la ETA
 * con tráfico (Track C). Idempotente: limpia y reconstruye SOLO esa franja; no toca las demás columnas.
 *
 * Dry-run por defecto (solo describe el plan); exige `--force` para escribir (convención de backfill del
 * proyecto). La ventana se acota a `--days` (los pings crudos se podan a los ~60 días, así que no tiene sentido
 * pedir más que la retención).
 *
 * Texto visible en inglés (regla de consola/admin); comentarios en español.
 */
final class RebuildHourlyStreetSpeedCommand extends Command
{
    protected $signature = 'telemetry:streets:rebuild-hourly {--days=30 : Days back to rebuild (excludes today)} {--force : Actually write (otherwise dry-run)}';

    protected $description = 'Rebuild per-hour and per-day-of-week street speed (speed_by_hour, speed_by_dow_hour) from raw pings for traffic-aware ETA.';

    public function handle(CommandBus $commands): int
    {
        $days = max(1, (int) $this->option('days'));

        if (!$this->option('force')) {
            $this->warn('Dry-run: nothing written. This would RESET speed_by_hour and speed_by_dow_hour on all street segments and');
            $this->warn("replay the last {$days} day(s) of pings into it (other columns untouched).");
            $this->line("Run with --force to apply: php artisan telemetry:streets:rebuild-hourly --days={$days} --force");

            return self::SUCCESS;
        }

        $commands->dispatch(new RebuildHourlySpeed($days));

        $this->info("Per-hour street speed rebuilt from the last {$days} day(s) of pings.");

        return self::SUCCESS;
    }
}
