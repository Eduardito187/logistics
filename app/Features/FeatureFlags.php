<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Feature flags runtime in-house (ADR 013): resuelve si un interruptor de producto está activo, leyendo
 * la tabla `feature_flags` que el admin togglea en caliente, con despliegue por porcentaje.
 *
 * SIN dependencias externas (nada de Pennant/Unleash): Laravel puro. Pensado para registrarse como
 * SINGLETON. Es octane-safe: NO usa estáticas memoizadoras; el cacheo de filas vive en la caché de la
 * aplicación (TTL corto, forma primitiva — regla 7), invalidada al togglear. El estado del request no se
 * guarda en propiedades que sobrevivan entre requests.
 *
 * FAIL-SAFE: si la tabla no existe (fresh docker) o hay un error de base, cada flag vale su `$default`.
 */
final class FeatureFlags
{
    /** Clave única de caché con TODAS las filas en forma primitiva (regla 7: nunca el objeto de dominio). */
    private const string CACHE_KEY = 'features:flags:all';

    /**
     * ¿El flag `$name` está activo para `$scopeKey`? Si no hay fila (o la tabla/DB no está), vale `$default`.
     *
     * Semántica de la fila:
     *  - `enabled = false`                      → false (interruptor maestro apagado).
     *  - `enabled = true` y `rollout >= 100`    → true (todos).
     *  - `enabled = true` y `rollout <= 0`      → false (nadie: hay que rampar el porcentaje).
     *  - `enabled = true` y `rollout` 1–99      → determinista por `scopeKey` (mismo scopeKey → misma
     *    decisión): `crc32($name.'|'.$scopeKey) % 100 < rollout`.
     */
    public function active(string $name, ?string $scopeKey = null, bool $default = false): bool
    {
        $row = $this->rows()[$name] ?? null;

        return $this->evaluate($row, $name, $scopeKey, $default);
    }

    /**
     * Decisión PURA (sin I/O): recibe la fila ya cargada (o null) y resuelve. Separada para poder probar
     * el cálculo del despliegue sin base de datos.
     *
     * @param array{enabled: bool, rollout_percentage: int}|null $row
     */
    public function evaluate(?array $row, string $name, ?string $scopeKey, bool $default): bool
    {
        if ($row === null) {
            return $default;
        }

        if (!$row['enabled']) {
            return false;
        }

        $rollout = $row['rollout_percentage'];
        if ($rollout >= 100) {
            return true;
        }

        if ($rollout <= 0) {
            return false;
        }

        return $this->bucket($name, $scopeKey) < $rollout;
    }

    /**
     * Cubo determinista 0–99 para el par (flag, scopeKey). Mismo scopeKey → mismo cubo (decisión estable).
     * Expuesto para poder verificar el determinismo en pruebas unitarias.
     */
    public function bucket(string $name, ?string $scopeKey): int
    {
        return (int) (crc32($name.'|'.($scopeKey ?? '')) % 100);
    }

    /**
     * Invalida la caché de lectura. Lo llama el modelo al guardarse/borrarse (toggle del admin): el
     * cambio surte efecto de inmediato, sin esperar al TTL.
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Filas de flags indexadas por `name`, en forma primitiva. Cacheadas con TTL corto; fail-safe ante
     * tabla inexistente o error de base (devuelve [] → cada flag cae a su default).
     *
     * @return array<string, array{enabled: bool, rollout_percentage: int}>
     */
    private function rows(): array
    {
        try {
            $ttl = (int) config('features.cache_ttl', 10);

            if ($ttl <= 0) {
                return $this->loadRows();
            }

            /** @var array<string, array{enabled: bool, rollout_percentage: int}> $rows */
            $rows = Cache::remember(self::CACHE_KEY, $ttl, fn (): array => $this->loadRows());

            return $rows;
        } catch (Throwable $e) {
            // Fail-safe: nunca romper un request por los flags. Se registra en debug y se cae al default.
            Log::debug('Feature flags unavailable, falling back to defaults.', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Lee las filas de la tabla. Si la tabla no existe (fresh docker), devuelve [] sin error. Un error de
     * base real escapa como excepción y lo captura {@see rows()} (no se cachea la falla).
     *
     * @return array<string, array{enabled: bool, rollout_percentage: int}>
     */
    private function loadRows(): array
    {
        if (!Schema::hasTable('feature_flags')) {
            return [];
        }

        $records = DB::table('feature_flags')->get(['name', 'enabled', 'rollout_percentage']);

        $rows = [];
        foreach ($records as $record) {
            /** @var \stdClass $record */
            $rows[(string) $record->name] = [
                'enabled' => (bool) $record->enabled,
                'rollout_percentage' => (int) $record->rollout_percentage,
            ];
        }

        return $rows;
    }
}
