<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

/**
 * Claves de caché (Valkey) de los KPIs operativos del día (frente B2 — concurrencia a escala).
 *
 * Centraliza la convención para que la pueblen el caché cacheante ({@see DailyKpisCache}) al leer y el
 * observador del outbox al invalidar, así la forma de la clave no se repite en ningún otro lado. El
 * prefijo lleva el nombre del contexto para que no colisione con otros bounded contexts.
 *
 * Dos clases de clave:
 *  - la ENTRADA por consulta: lleva la "generación" del día + el SHA-256 de las partes del alcance
 *    (date/scope/node/vehicle/driver), así dos usuarios con distinto alcance NUNCA comparten entrada;
 *  - el CONTADOR de generación por día: un entero que el observador sube cuando un hecho cambia los KPIs
 *    de esa fecha. Al subir, todas las entradas de ese día (de cualquier alcance) quedan huérfanas sin
 *    borrarlas una por una (invalidación sin borrado por patrón). El TTL es la red de seguridad por si el
 *    contador se pierde (caché volátil).
 */
final class DailyKpisCacheKey
{
    /** Prefijo de la entrada. Subir la versión si cambia la forma primitiva de {@see DailyKpisView}. */
    private const string PREFIX = 'logistics:shipments:kpis:v1:';

    /** Prefijo del contador de generación por día. */
    private const string GENERATION_PREFIX = 'logistics:shipments:kpis:gen:';

    /**
     * Clave de la entrada por consulta: generación del día + hash de las partes del alcance.
     */
    public static function forQuery(
        int $generation,
        string $date,
        string $scope,
        ?string $nodeId,
        ?string $vehicleId,
        ?string $driverId,
    ): string {
        $parts = [
            'date' => self::day($date),
            'scope' => $scope,
            'node' => $nodeId,
            'vehicle' => $vehicleId,
            'driver' => $driverId,
        ];

        return self::PREFIX.'g'.$generation.':'.hash('sha256', (string) json_encode($parts));
    }

    /**
     * Clave del contador de generación de un día 'Y-m-d' (se sube al invalidar). Se recorta a los 10
     * primeros caracteres por si llega con hora, para que todo el día comparta contador.
     */
    public static function generationForDate(string $date): string
    {
        return self::GENERATION_PREFIX.self::day($date);
    }

    private static function day(string $date): string
    {
        return substr($date, 0, 10);
    }
}
