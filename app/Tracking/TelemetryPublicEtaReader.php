<?php

declare(strict_types=1);

namespace App\Tracking;

use Logistics\Telemetry\Application\Contract\ShipmentEtaProjectionReader;
use Logistics\Tracking\Application\Contract\PublicEtaReader;
use Logistics\Tracking\Application\ReadModel\ReadableEta;

/**
 * Adaptador del composition root (L1): implementa el puerto de LECTURA de ETA del contexto de seguimiento
 * leyendo la proyección ya calculada por telemetry (Track C / C3, tabla telemetry_stop_etas). Vive en `app/`
 * porque cruza dos contextos; cuando telemetry se extraiga a un servicio, acá iría la llamada de red.
 *
 * Fail-open: sin envío, sin fila o sin hora estimada → null (la página pública simplemente no muestra ETA).
 * La provenance es gruesa (`trafficAware`) y NO revela el método interno: es "predictiva" solo si el flag de
 * tráfico (C3) está encendido Y la fila se calculó por ruta vial (`method` 'osrm'); si no, es geométrica.
 */
final readonly class TelemetryPublicEtaReader implements PublicEtaReader
{
    public function __construct(
        private ShipmentEtaProjectionReader $telemetry,
        private int $windowMinutes,
        private bool $trafficAwareEnabled,
    ) {}

    public function readableEtaFor(?string $shipmentId): ?ReadableEta
    {
        if ($shipmentId === null) {
            return null;
        }

        $row = $this->telemetry->forShipment($shipmentId);

        if ($row === null) {
            return null;
        }

        $trafficAware = $this->trafficAwareEnabled && $row['method'] === 'osrm';

        return new ReadableEta($row['eta_at'], $this->windowMinutes, $trafficAware);
    }
}
