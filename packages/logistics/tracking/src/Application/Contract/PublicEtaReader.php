<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Contract;

use Logistics\Tracking\Application\ReadModel\ReadableEta;
use Logistics\Tracking\Application\Service\NullPublicEtaReader;

/**
 * Puerto de LECTURA de la ETA predictiva (Track C / C3) para la página pública de rastreo (L1).
 *
 * El contexto de seguimiento NO estima ETAs: ese cálculo vive en telemetry (TrafficAwareRoadDurationEstimator
 * consciente de tráfico cuando `TELEMETRY_ETA_TRAFFIC_AWARE` está encendido, o la duración geométrica de
 * respaldo cuando no). Este puerto es la COSTURA entre contextos: el read-side público pide "¿hay ETA para
 * este envío?" y recibe un {@see ReadableEta} ya resuelto, o null.
 *
 * FAIL-OPEN por contrato: nunca lanza y nunca hace I/O externo síncrono. Si no hay ETA (flag apagado, sin
 * vehículo ligado, scheduler sin correr, docker nuevo) devuelve null y la vista pública expone `eta`/`eta_window`
 * en null. La implementación por defecto ({@see NullPublicEtaReader})
 * siempre devuelve null; el adaptador real respaldado por telemetry lo liga el composition root.
 *
 * Recibe el `shipmentId` del agregado de seguimiento (clave de cruce interna, NUNCA se expone en el payload
 * público): puede ser null si el pedido aún no tiene envío ligado, en cuyo caso no hay ETA.
 */
interface PublicEtaReader
{
    public function readableEtaFor(?string $shipmentId): ?ReadableEta;
}
