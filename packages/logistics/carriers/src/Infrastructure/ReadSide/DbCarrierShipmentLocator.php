<?php

declare(strict_types=1);

namespace Logistics\Carriers\Infrastructure\ReadSide;

use Illuminate\Support\Facades\DB;
use Logistics\Carriers\Application\Contract\CarrierShipmentLocator;
use Logistics\Carriers\Application\ReadModel\CarrierShipmentLocation;

/**
 * Lector SQL que ubica un envío en su viaje de transportista (CQRS, lado de lectura).
 *
 * Una sola consulta: une la carga (`carrier_trip_shipments`) con la cabecera del viaje (`carrier_trips`)
 * por envío. Si el envío está en más de un viaje (reasignación), toma el viaje más reciente por fecha
 * programada. Solo lee tablas de ESTE contexto: no acopla con el dominio de shipments ni de network.
 */
final readonly class DbCarrierShipmentLocator implements CarrierShipmentLocator
{
    public function locate(string $shipmentId): ?CarrierShipmentLocation
    {
        $shipmentId = strtolower(trim($shipmentId));
        if ($shipmentId === '') {
            return null;
        }

        $row = DB::table('carrier_trip_shipments as cts')
            ->join('carrier_trips as t', 't.id', '=', 'cts.trip_id')
            ->where('cts.shipment_id', $shipmentId)
            ->orderByDesc('t.scheduled_at')
            ->orderByDesc('t.id')
            ->first(['t.carrier_id', 't.corridor_from', 't.corridor_to']);

        if ($row === null) {
            return null;
        }

        return new CarrierShipmentLocation(
            self::str($row->carrier_id),
            self::str($row->corridor_from),
            self::str($row->corridor_to),
        );
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
