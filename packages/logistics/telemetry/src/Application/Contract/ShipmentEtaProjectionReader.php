<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Application\Contract;

use DateTimeImmutable;

/**
 * Puerto de LECTURA de la ETA dinámica ya calculada por envío (proyección `telemetry_stop_etas`, una fila
 * por envío pendiente, PK `shipment_id`). La escribe `telemetry:refresh-etas`; acá solo se lee.
 *
 * Existe para que otro contexto (seguimiento, L1) obtenga la hora estimada de llegada de un envío sin
 * conocer el esquema de telemetry ni hacer I/O externo. `method` ('osrm' | 'straight_line') permite al
 * consumidor derivar una provenance gruesa sin exponer el algoritmo. Devuelve null cuando no hay ETA
 * calculada o la hora es nula (fail-open: nunca lanza por ausencia de dato).
 */
interface ShipmentEtaProjectionReader
{
    /**
     * @return array{eta_at: DateTimeImmutable, method: string}|null
     */
    public function forShipment(string $shipmentId): ?array;
}
