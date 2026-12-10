<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Logistics\Shipments\Application\Contract\DailyKpisReader;
use Logistics\Shipments\Application\ReadModel\DailyKpisView;
use Throwable;

/**
 * Decorador cacheado del lector de KPIs del día: sirve los indicadores desde Valkey y solo delega en el
 * lector en vivo (la base) cuando la entrada no existe o toca refrescarla (frente B2 — concurrencia).
 *
 * Seguro por defecto y DEGRADABLE:
 * - Si el caché está deshabilitado por config, lee siempre en vivo.
 * - Si el caché falla (Valkey caído, entrada corrupta) NO se cae el tablero: se reporta y se lee en vivo.
 *   Si lo que falló fue la base, esa segunda lectura vuelve a lanzar y el error sigue su curso normal.
 * - Nunca cachea el objeto de dominio: {@see DailyKpisCache} guarda la forma primitiva y aquí se
 *   reconstruye la vista. La invalidación por evento la hace el observador del outbox, no este lector.
 */
final readonly class CachedDailyKpisReader implements DailyKpisReader
{
    public function __construct(
        private DailyKpisReader $inner,
        private DailyKpisCache $cache,
    ) {}

    public function daily(
        string $date,
        string $scope,
        ?string $nodeId = null,
        ?string $vehicleId = null,
        ?string $driverId = null,
    ): DailyKpisView {
        if (!$this->cache->enabled()) {
            return $this->inner->daily($date, $scope, $nodeId, $vehicleId, $driverId);
        }

        try {
            $primitive = $this->cache->remember(
                $date,
                $scope,
                $nodeId,
                $vehicleId,
                $driverId,
                fn (): array => $this->inner->daily($date, $scope, $nodeId, $vehicleId, $driverId)->toArray(),
            );
        } catch (Throwable $e) {
            report($e);

            return $this->inner->daily($date, $scope, $nodeId, $vehicleId, $driverId);
        }

        return DailyKpisView::fromArray($primitive);
    }
}
