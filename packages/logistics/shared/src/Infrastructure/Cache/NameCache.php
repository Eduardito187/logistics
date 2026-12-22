<?php

declare(strict_types=1);

namespace Logistics\Shared\Infrastructure\Cache;

use Illuminate\Support\Facades\Cache;

/**
 * Caché de 2 NIVELES para los MAPAS DE NOMBRES del admin/ReadModels (FK UUID → etiqueta legible:
 * producto «Nombre · SKU», nodo «Nombre (código)», placa de vehículo, etc.). Centraliza el patrón que
 * antes repetía cada helper `*Names`/`*ReadNames` con un `Cache::remember(clave, 60, …)` suelto.
 *
 * NIVELES:
 *  1) Memo POR-REQUEST: el array `$memo` de ESTA instancia. El contenedor la resuelve como `scoped`
 *     (una por request), así que se crea de nuevo en cada request y NO persiste entre requests. Esto es
 *     la clave Octane-safe: a diferencia de una propiedad `static ?array` (que bajo Octane vive en el
 *     worker entre requests → sirve datos viejos y la memoria crece sin techo), el memo scoped se
 *     descarta al terminar el request. Evita el round-trip repetido a Valkey cuando una misma tabla
 *     pinta decenas de filas en un solo render.
 *  2) VALKEY con TTL: `Cache::remember(clave, ttl, …)`. Gateado por el flag `ADMIN_NAME_CACHE_TTL`
 *     (segundos). Si el TTL es 0, el nivel 2 se desactiva y solo queda el memo por-request (útil para
 *     entornos sin Valkey o para forzar datos siempre frescos dentro del request). Con el default (60s)
 *     el comportamiento es IDÉNTICO al anterior (mismos valores, misma clave, mismo TTL), más el memo.
 *
 * REGLAS:
 *  - Se cachea SIEMPRE la forma PRIMITIVA (array/string), nunca objetos de dominio (regla 7).
 *  - FAIL-OPEN: si Valkey no está disponible y lanza, se resuelve igual con el closure (sin romper el
 *    panel); el valor queda al menos en el memo por-request.
 *  - Las claves las provee cada helper (prefijo `admin:` estable, sin datos de request), de modo que
 *    helpers que leen la MISMA tabla comparten clave (p. ej. `admin:vehicle-plates`).
 */
final class NameCache
{
    /**
     * Nivel 1 — memo por-request. Guarda la forma primitiva ya resuelta por clave. Al ser una propiedad
     * de instancia (scoped), se reinicia en cada request: Octane-safe (ni staleness ni fuga de memoria).
     *
     * @var array<string, mixed>
     */
    private array $memo = [];

    /**
     * @param int $ttlSeconds TTL del nivel 2 (Valkey), de `config('logistics-shared.admin_name_cache_ttl')`
     *                        alimentado por `ADMIN_NAME_CACHE_TTL`. 0 (o menos) = sin Valkey, solo memo
     *                        por-request.
     */
    public function __construct(private readonly int $ttlSeconds) {}

    /**
     * Resuelve un valor de nombres con los 2 niveles. El closure DEBE devolver una forma primitiva
     * (array o string); nunca un objeto de dominio (regla 7).
     *
     * @template TValue
     *
     * @param  (callable(): TValue) $resolver
     * @return TValue
     */
    public function remember(string $key, callable $resolver): mixed
    {
        if (array_key_exists($key, $this->memo)) {
            /** @var TValue */
            return $this->memo[$key];
        }

        $value = $this->resolveFromStore($key, $resolver);
        $this->memo[$key] = $value;

        return $value;
    }

    /**
     * Lee un valor string por clave desde los 2 niveles (memo por-request → Valkey), sin resolverlo: lo
     * usan los helpers que cachean POR-ID en lote (unit_id, sku…) con su propio WHERE IN. Devuelve null si
     * no está cacheado en ningún nivel (o si Valkey no está disponible: fail-open).
     */
    public function cachedString(string $key): ?string
    {
        if (array_key_exists($key, $this->memo)) {
            $memoized = $this->memo[$key];

            return is_string($memoized) ? $memoized : null;
        }

        if ($this->ttlSeconds <= 0) {
            return null;
        }

        try {
            $cached = Cache::get($key);
        } catch (\Throwable) {
            // Fail-open: Valkey caído → como si no estuviera cacheado; el helper lo resolverá.
            return null;
        }

        if (is_string($cached)) {
            $this->memo[$key] = $cached;

            return $cached;
        }

        return null;
    }

    /**
     * Guarda un valor string ya resuelto en los 2 niveles (memo por-request + Valkey con TTL si el flag
     * está activo). Complemento de `cachedString()` para los helpers que resuelven por-id en lote.
     */
    public function putString(string $key, string $value): void
    {
        $this->memo[$key] = $value;

        if ($this->ttlSeconds <= 0) {
            return;
        }

        try {
            Cache::put($key, $value, $this->ttlSeconds);
        } catch (\Throwable) {
            // Fail-open: si no se puede persistir en Valkey, basta el memo por-request de este request.
        }
    }

    /**
     * Nivel 2: Valkey con TTL si el flag está activo; si no (TTL ≤ 0), se resuelve directo. Fail-open ante
     * cualquier error del store.
     *
     * @template TValue
     *
     * @param  (callable(): TValue) $resolver
     * @return TValue
     */
    private function resolveFromStore(string $key, callable $resolver): mixed
    {
        if ($this->ttlSeconds <= 0) {
            return $resolver();
        }

        try {
            /** @var TValue */
            return Cache::remember($key, $this->ttlSeconds, static fn () => $resolver());
        } catch (\Throwable) {
            // Fail-open: Valkey no disponible → se resuelve con el closure (queda en el memo por-request).
            return $resolver();
        }
    }
}
