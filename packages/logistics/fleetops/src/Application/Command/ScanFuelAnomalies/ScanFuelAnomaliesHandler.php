<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\Command\ScanFuelAnomalies;

use DateTimeImmutable;
use Logistics\FleetOps\Application\ReadModel\FuelAnomalyView;
use Logistics\FleetOps\Domain\Contract\FuelAnomalyReadStore;
use Logistics\FleetOps\Domain\Event\FleetFuelAnomaliesDetected;
use Logistics\FleetOps\Domain\Service\FuelAnomalyScanner;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Barrido DETECTIVE de anomalías de combustible (C4) sobre todos los vehículos. Si encuentra al menos una,
 * emite un único evento de resumen al outbox (FleetFuelAnomaliesDetected); el relay avisa al supervisor. Sin
 * I/O externo síncrono (principio 4) y sin ajustar nada. Deja el resumen de la última corrida para el comando
 * de consola (que además decide el exit code).
 *
 * @implements CommandHandler<ScanFuelAnomalies>
 */
final class ScanFuelAnomaliesHandler implements CommandHandler
{
    /** Tope de anomalías que viajan en el payload del evento, para no inflar el outbox. */
    private const int MAX_ITEMS_IN_EVENT = 200;

    private FuelAnomalyView $lastView;

    private bool $lastEmitted = false;

    public function __construct(
        private readonly FuelAnomalyReadStore $store,
        private readonly FuelAnomalyScanner $scanner,
        private readonly RecordDomainEvents $recordEvents,
        private readonly Clock $clock,
    ) {
        $this->lastView = new FuelAnomalyView([]);
    }

    public function handle(Command $command): void
    {
        assert($command instanceof ScanFuelAnomalies);

        $asOf = $command->referenceDate !== null
            ? new DateTimeImmutable($command->referenceDate)
            : $this->clock->now();

        $zThreshold = $command->zThreshold ?? (float) config('logistics-fleetops.anomaly.z_threshold', 2.0);
        $minGapHours = $command->minGapHours ?? (float) config('logistics-fleetops.anomaly.min_gap_hours', 2.0);
        $maxJumpKm = $command->maxOdometerJumpKm ?? (int) config('logistics-fleetops.anomaly.max_odometer_jump_km', 2000);
        $sinceDays = $command->sinceDays ?? (int) config('logistics-fleetops.anomaly.lookback_days', 365);

        $since = $sinceDays > 0 ? $asOf->modify("-{$sinceDays} days") : null;

        $anomalies = $this->scanner->scan(
            $this->store->allSeries($since),
            max(0.0, $zThreshold),
            max(0.0, $minGapHours),
            max(1, $maxJumpKm),
        );

        $this->lastView = new FuelAnomalyView($anomalies);
        $this->lastEmitted = false;

        if ($anomalies === []) {
            return;
        }

        $items = array_slice($this->lastView->toArray()['anomalies'], 0, self::MAX_ITEMS_IN_EVENT);

        $event = new FleetFuelAnomaliesDetected(
            'fleetops-fuel-anomalies-'.$asOf->format('Y-m-d'),
            $asOf->format('Y-m-d'),
            count($anomalies),
            $this->lastView->bySeverity(),
            array_values($items),
        );

        $this->recordEvents->record([$event], 'fleetops.fuel_anomalies');
        $this->lastEmitted = true;
    }

    public function lastView(): FuelAnomalyView
    {
        return $this->lastView;
    }

    public function lastTotal(): int
    {
        return count($this->lastView->anomalies);
    }

    public function lastEmitted(): bool
    {
        return $this->lastEmitted;
    }
}
