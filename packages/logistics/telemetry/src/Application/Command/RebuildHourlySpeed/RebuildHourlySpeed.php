<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Application\Command\RebuildHourlySpeed;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de REPOBLAR la velocidad-por-hora (`speed_by_hour`) del histórico de calles desde los pings crudos
 * de los últimos `days` días. Pensado para rellenar la columna nueva (ETA con tráfico / Track C) sobre datos
 * ya existentes, de forma IDEMPOTENTE: primero limpia `speed_by_hour` en todos los segmentos y luego reconstruye
 * esa franja replayando el rango, SIN tocar las demás columnas (muestras, promedio, histograma, tiempo total),
 * que las mantiene el agregado diario. Corre en segundo plano, nunca en un request.
 *
 * - `days`: ventana hacia atrás (en días, sin incluir hoy) a reconstruir.
 */
final readonly class RebuildHourlySpeed implements Command
{
    public function __construct(
        public int $days,
    ) {}
}
