<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Service;

use Logistics\Tracking\Application\Contract\PublicEtaReader;
use Logistics\Tracking\Application\ReadModel\ReadableEta;

/**
 * Implementación por defecto (null-object) del puerto {@see PublicEtaReader}: SIEMPRE devuelve null.
 *
 * Es el fallback fail-open del read-side público: con ella, la plataforma funciona en cualquier entorno
 * (docker nuevo, flag de ETA apagado, telemetry no ligado) sin ETA predictiva — el payload expone `eta`,
 * `eta_window` y `eta_source` en null y nada se rompe (regla "funciona en docker nuevo"). El composition
 * root la reemplaza por el adaptador real respaldado por telemetry cuando corresponde.
 */
final readonly class NullPublicEtaReader implements PublicEtaReader
{
    public function readableEtaFor(?string $shipmentId): ?ReadableEta
    {
        return null;
    }
}
