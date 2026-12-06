<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\ReadSide;

use Illuminate\Cache\Repository;
use Logistics\Tracking\Application\Contract\PublicTrackingLocator;
use Throwable;

/**
 * Decorador CACHEADO de la resolución referencia → token: el iframe embebible pollea por referencia, así
 * que el mapeo se sirve desde Valkey y solo delega en la base cuando la entrada no existe.
 *
 * El mapeo referencia → token es INMUTABLE una vez que el seguimiento existe (el token no cambia), por lo
 * que un acierto se guarda con un TTL largo. Una referencia que aún no resuelve (el pedido existe pero su
 * seguimiento todavía no) se guarda en NEGATIVO con un TTL corto: un barrido de referencias inexistentes no
 * golpea la base, y una referencia que recién abre su seguimiento se resuelve al vencer ese TTL corto.
 *
 * Seguro por defecto: si el caché falla (Valkey caído) NO se cae la resolución, se lee en vivo. Octane-safe:
 * no memoiza nada en el proceso. La clave lleva el SHA-256 de la referencia, no la referencia en claro.
 */
final readonly class CachedPublicTrackingLocator implements PublicTrackingLocator
{
    /** Prefijo de la clave. Subir la versión si cambia la forma del valor guardado. */
    private const string KEY_PREFIX = 'tracking:ref-token:v1:';

    /** Centinela del caché negativo: la referencia no resolvió (se distingue de "no está en caché"). */
    private const string MISS = '';

    private int $ttlHit;

    private int $ttlMiss;

    public function __construct(
        private PublicTrackingLocator $inner,
        private Repository $store,
        private bool $enabled,
        int $ttlHit,
        int $ttlMiss,
    ) {
        // Valores defensivos: una config en cero o negativa no debe dejar entradas eternas ni apagar el
        // caché negativo.
        $this->ttlHit = max(1, $ttlHit);
        $this->ttlMiss = max(1, $ttlMiss);
    }

    public function tokenForReference(string $reference): ?string
    {
        $ref = trim($reference);
        if ($ref === '') {
            return null;
        }

        if (!$this->enabled) {
            return $this->inner->tokenForReference($ref);
        }

        return $this->lookupCached($ref);
    }

    /**
     * Resuelve la referencia por el caché; en miss la resuelve en vivo y la guarda (acierto con TTL largo,
     * miss con TTL corto). Si el caché no está disponible, degrada a lectura en vivo.
     */
    private function lookupCached(string $ref): ?string
    {
        $key = self::KEY_PREFIX.hash('sha256', $ref);

        try {
            $cached = $this->store->get($key);
            if (is_string($cached)) {
                return $cached === self::MISS ? null : $cached;
            }

            $token = $this->inner->tokenForReference($ref);
            $this->store->put(
                $key,
                $token ?? self::MISS,
                $token === null ? $this->ttlMiss : $this->ttlHit,
            );

            return $token;
        } catch (Throwable $e) {
            // Caché no disponible: se degrada a lectura en vivo. Si lo que falló fue la base, esta segunda
            // lectura vuelve a lanzar y el error sigue su curso normal.
            report($e);

            return $this->inner->tokenForReference($ref);
        }
    }
}
