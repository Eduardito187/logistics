<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Infrastructure\Console;

use Illuminate\Console\Command;
use Logistics\FleetOps\Application\Command\ScanFuelAnomalies\ScanFuelAnomalies;
use Logistics\FleetOps\Application\Command\ScanFuelAnomalies\ScanFuelAnomaliesHandler;

/**
 * Barrido DETECTIVE de anomalías de combustible por regla (C4). Lo corre el scheduler (diario) o se invoca a
 * mano. Delega en el handler, que detecta y —si hay algo— emite la alerta al outbox. Imprime el resumen y
 * devuelve un exit code !=0 cuando hay anomalías (como los health checks), para que la corrida programada o
 * CI lo note. No ajusta ni corrige nada.
 *
 * Texto visible en inglés (regla de consola); comentarios en español.
 */
final class ScanFuelAnomaliesCommand extends Command
{
    protected $signature = 'logistics:fleetops:scan-fuel-anomalies {--since-days= : Only analyze refuels within the last N days (overrides config)}';

    protected $description = 'Scan fleet fuel logs for rule-based anomalies (efficiency outliers, tank over-capacity, odometer jumps, rapid refuels) and alert the supervisor via the outbox';

    public function handle(ScanFuelAnomaliesHandler $handler): int
    {
        $rawSinceDays = $this->option('since-days');

        $handler->handle(new ScanFuelAnomalies(
            sinceDays: is_numeric($rawSinceDays) ? (int) $rawSinceDays : null,
        ));

        $total = $handler->lastTotal();

        if ($total === 0) {
            $this->info('Fuel anomaly scan finished: no anomalies detected.');

            return self::SUCCESS;
        }

        $breakdown = [];
        foreach ($handler->lastView()->bySeverity() as $severity => $count) {
            $breakdown[] = "{$count} {$severity}";
        }

        $this->warn(sprintf(
            'Fuel anomaly scan finished: %d anomaly(ies) detected (%s); alert %s.',
            $total,
            implode(', ', $breakdown),
            $handler->lastEmitted() ? 'emitted' : 'skipped',
        ));

        // Exit !=0 ante anomalías (detective, como los health checks): la corrida/CI lo nota.
        return self::FAILURE;
    }
}
