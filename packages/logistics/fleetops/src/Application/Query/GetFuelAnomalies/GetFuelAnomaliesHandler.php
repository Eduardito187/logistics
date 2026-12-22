<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\Query\GetFuelAnomalies;

use Logistics\FleetOps\Application\ReadModel\FuelAnomalyView;
use Logistics\FleetOps\Domain\Contract\FuelAnomalyReadStore;
use Logistics\FleetOps\Domain\Service\FuelAnomalyScanner;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Corre el detector de anomalías de combustible (C4) sobre las cargas del read store y devuelve la lista
 * acotada al tope pedido. El cómputo es del dominio puro ({@see FuelAnomalyScanner}); la ventana `sinceDays`
 * se resuelve acá contra el reloj inyectado (borde) para no mezclar relojes.
 *
 * @implements QueryHandler<GetFuelAnomalies, FuelAnomalyView>
 */
final readonly class GetFuelAnomaliesHandler implements QueryHandler
{
    public function __construct(
        private FuelAnomalyReadStore $store,
        private FuelAnomalyScanner $scanner,
        private Clock $clock,
    ) {}

    public function handle(Query $query): FuelAnomalyView
    {
        assert($query instanceof GetFuelAnomalies);

        $since = $query->sinceDays !== null && $query->sinceDays > 0
            ? $this->clock->now()->modify("-{$query->sinceDays} days")
            : null;

        if ($query->vehicleId !== null) {
            $single = $this->store->seriesForVehicle($query->vehicleId, $since);
            $series = $single !== null ? [$single] : [];
        } else {
            $series = $this->store->allSeries($since);
        }

        $anomalies = $this->scanner->scan(
            $series,
            max(0.0, $query->zThreshold),
            max(0.0, $query->minGapHours),
            max(1, $query->maxOdometerJumpKm),
        );

        return new FuelAnomalyView(array_slice($anomalies, 0, max(1, $query->limit)));
    }
}
