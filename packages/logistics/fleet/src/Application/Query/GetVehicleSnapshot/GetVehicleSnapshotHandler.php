<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\Query\GetVehicleSnapshot;

use Logistics\Fleet\Application\Contract\VehicleSnapshotReader;
use Logistics\Fleet\Application\ReadModel\VehicleSnapshotView;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * @implements QueryHandler<GetVehicleSnapshot, VehicleSnapshotView|null>
 */
final readonly class GetVehicleSnapshotHandler implements QueryHandler
{
    public function __construct(
        private VehicleSnapshotReader $reader,
    ) {}

    public function handle(Query $query): ?VehicleSnapshotView
    {
        assert($query instanceof GetVehicleSnapshot);

        return $this->reader->snapshot($query->vehicleId);
    }
}
