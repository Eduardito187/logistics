<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\ReadModel;

use DateTimeImmutable;
use Logistics\Tracking\Application\Contract\PublicEtaReader;

/**
 * ETA legible para la página pública de rastreo (L1): la hora estimada de llegada del envío a la parada
 * del cliente, MÁS una ventana de incertidumbre y de dónde salió la estimación.
 *
 * Es lo que devuelve el puerto {@see PublicEtaReader}: el contexto
 * de seguimiento NO calcula ETAs (eso vive en telemetry, Track C / C3), solo LEE el resultado ya calculado
 * y lo proyecta en la vista pública. `trafficAware` distingue la ETA predictiva consciente de tráfico (C3,
 * con el flag `TELEMETRY_ETA_TRAFFIC_AWARE`) de la geométrica de respaldo; el payload no revela el método
 * interno, solo una provenance gruesa ("predicted" vs "planned").
 *
 * `windowMinutes` es el SEMI-ancho de la ventana (± minutos alrededor de `at`): el adaptador puede abrirla
 * más para estimaciones menos confiables. Inmutable; sin Laravel ni helpers globales (capa Application).
 */
final readonly class ReadableEta
{
    public function __construct(
        public DateTimeImmutable $at,
        public int $windowMinutes,
        public bool $trafficAware,
    ) {}
}
