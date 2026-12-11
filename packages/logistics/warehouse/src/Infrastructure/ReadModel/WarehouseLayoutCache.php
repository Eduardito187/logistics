<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\ReadModel;

use Closure;
use Illuminate\Cache\Repository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\CachedWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Realtime\WarehouseLayoutCacheInvalidator;

/**
 * Caché (Valkey) del layout 3D de un nodo (W-068). El render del gemelo arma el layout con 5 consultas
 * agregadas (envolvente, bins con ocupación, contenido por bin, rotación y antigüedad); sin caché cada
 * apertura del visor las repite. Esta caché sirve la FORMA PRIMITIVA del layout (array) —nunca el objeto de
 * dominio (regla 7 del proyecto)— y el {@see CachedWarehouseQueryStore}
 * la reconstruye como ReadModel.
 *
 * Único dueño de las CLAVES y los TTL: lo usan el store cacheado para leer y el observador del outbox
 * ({@see WarehouseLayoutCacheInvalidator}) para invalidar.
 *
 * - Anti-stampede con `Cache::flexible`: fresco `ttlFresh` s; hasta `ttlStale` s sirve el valor guardado y UN
 *   solo request lo recalcula en segundo plano. Varias aperturas del visor no recalculan todas contra la base.
 * - Invalidación por EVENTO: la clave incluye la "generación" del nodo (un contador que el observador sube
 *   cuando un hecho cambia el layout de ese nodo). Al subir, la entrada vieja deja de consultarse y se
 *   recalcula; es invalidación sin borrado por patrón. El TTL es la red de seguridad si el contador se pierde.
 *
 * La invalidación corre en el worker del outbox DESPUÉS del commit del cambio, así que nunca repuebla con
 * estado pre-commit. Octane-safe: no memoiza nada en el proceso; el estado vive solo en el store.
 */
final class WarehouseLayoutCache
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
     * Devuelve el layout primitivo del nodo; si no está (o venció la generación) lo resuelve con `$resolver`.
     *
     * @param  Closure(): array<string, mixed> $resolver
     * @return array<string, mixed>
     */
    public function remember(string $nodeId, Closure $resolver): array
    {
        $key = WarehouseLayoutCacheKey::forNode($this->generation($nodeId), $nodeId);

        /** @var array<string, mixed> $layout */
        $layout = $this->store->flexible($key, [$this->ttlFresh, $this->ttlStale], $resolver);

        return $layout;
    }

    /**
     * Sube la generación del nodo: invalida su entrada de layout. La dispara el observador del outbox.
     * Idempotente a efectos del caché: subir de más solo cuesta un recálculo.
     */
    public function bump(string $nodeId): void
    {
        $this->store->increment(WarehouseLayoutCacheKey::generationForNode($nodeId));
    }

    /** Generación vigente del nodo (0 si el contador nunca se subió o se perdió). */
    public function generation(string $nodeId): int
    {
        return (int) $this->store->get(WarehouseLayoutCacheKey::generationForNode($nodeId), 0);
    }
}
