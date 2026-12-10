<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Closure;
use Illuminate\Cache\Repository;

/**
 * Caché (Valkey) de los KPIs operativos del día (frente B2 — concurrencia a escala). Único dueño de las
 * CLAVES y los TTL: lo usan el lector cacheado ({@see CachedDailyKpisReader}) para leer y el observador
 * del outbox para invalidar, así la forma de la clave vive en un solo lugar.
 *
 * - Guarda la forma PRIMITIVA de los KPIs (array), nunca el objeto de dominio (regla 7 del proyecto).
 * - Anti-stampede con `Cache::flexible`: fresco `ttlFresh` s; hasta `ttlStale` s sirve el valor guardado
 *   y UN solo request lo recalcula en segundo plano. Muchos teléfonos pidiendo el tablero del día no
 *   recalculan todos contra la base al vencer la ventana fresca.
 * - Invalidación por EVENTO: la clave incluye la "generación" del día (un contador que el observador sube
 *   cuando un hecho cambia los KPIs de esa fecha). Al subir, la entrada vieja deja de consultarse y se
 *   recalcula; es invalidación sin borrado por patrón (no hay que saber qué alcances tocar). El TTL es la
 *   red de seguridad por si el contador se pierde.
 *
 * La invalidación corre en el worker del outbox, DESPUÉS del commit del cambio, así que nunca repuebla
 * con estado pre-commit. Si el contador queda más alto de lo necesario (p. ej. un bump de una fecha que
 * al final no cambió), a lo sumo provoca un recálculo extra, nunca una lectura obsoleta.
 *
 * Octane-safe: no memoiza nada en el proceso; el estado vive solo en el store.
 */
final class DailyKpisCache
{
    private readonly int $ttlFresh;

    private readonly int $ttlStale;

    public function __construct(
        private readonly Repository $store,
        private readonly bool $enabled,
        int $ttlFresh,
        int $ttlStale,
    ) {
        // Valores defensivos: una config en cero o invertida no debe apagar el anti-stampede.
        $this->ttlFresh = max(1, $ttlFresh);
        $this->ttlStale = max($this->ttlFresh + 1, $ttlStale);
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Devuelve los KPIs primitivos del alcance; si no están (o venció la generación) los resuelve con
     * `$resolver`.
     *
     * @param  Closure(): array<string, mixed> $resolver
     * @return array<string, mixed>
     */
    public function remember(
        string $date,
        string $scope,
        ?string $nodeId,
        ?string $vehicleId,
        ?string $driverId,
        Closure $resolver,
    ): array {
        $key = DailyKpisCacheKey::forQuery($this->generation($date), $date, $scope, $nodeId, $vehicleId, $driverId);

        /** @var array<string, mixed> $snapshot */
        $snapshot = $this->store->flexible($key, [$this->ttlFresh, $this->ttlStale], $resolver);

        return $snapshot;
    }

    /**
     * Sube la generación del día: invalida todas las entradas de esa fecha (de cualquier alcance). Es la
     * operación que dispara el observador del outbox. Idempotente a efectos del caché: subir de más solo
     * cuesta un recálculo.
     */
    public function bump(string $date): void
    {
        $this->store->increment(DailyKpisCacheKey::generationForDate($date));
    }

    /** Generación vigente del día (0 si el contador nunca se subió o se perdió). */
    public function generation(string $date): int
    {
        return (int) $this->store->get(DailyKpisCacheKey::generationForDate($date), 0);
    }
}
