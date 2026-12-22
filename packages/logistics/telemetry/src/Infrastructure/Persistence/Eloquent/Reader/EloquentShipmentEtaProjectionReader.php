<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Reader;

use Logistics\Telemetry\Application\Contract\ShipmentEtaProjectionReader;
use Logistics\Telemetry\Infrastructure\Persistence\Eloquent\Model\StopEtaRecord;

/**
 * Lee la ETA dinámica de un envío desde `telemetry_stop_etas` (PK `shipment_id`). Consulta puntual por
 * clave primaria; devuelve null si no hay fila o si `eta_at` es nulo (fail-open).
 */
final class EloquentShipmentEtaProjectionReader implements ShipmentEtaProjectionReader
{
    public function forShipment(string $shipmentId): ?array
    {
        $row = StopEtaRecord::query()
            ->where('shipment_id', $shipmentId)
            ->first(['eta_at', 'method']);

        if ($row === null || $row->eta_at === null) {
            return null;
        }

        return [
            'eta_at' => $row->eta_at->toDateTimeImmutable(),
            'method' => $row->method,
        ];
    }
}
