<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Realtime;

/**
 * Parámetros de la señal de tiempo real de la ESCENA del gemelo (`warehouse.scene_updated`), leídos de la
 * config en cada llamada (sin estado en memoria: seguro con Octane / workers de larga vida).
 *
 * El tema de tiempo real del almacén vive en el propio contexto (autónomo, extraíble a servicio): no depende
 * del tiempo real de ejecución ni de la lista de temas de `logistics/shared`. El criterio de «¿hay a quién
 * emitir?» es el MISMO de toda la plataforma: `broadcasting.default` distinto de null/log, más un interruptor
 * propio del contexto.
 */
final class WarehouseRealtime
{
    /** Tema del canal de escena del almacén (sin prefijo `private-`): `warehouse.all`, `warehouse.node.<uuid>`. */
    public const string TOPIC = 'warehouse';

    /** Nombre del evento en el cliente. */
    public const string EVENT = 'warehouse.scene_updated';

    /** Ventana anti-ráfaga por defecto, en segundos. */
    public const int DEFAULT_DEBOUNCE_SECONDS = 2;

    /** Transportes que no entregan nada a un cliente. */
    private const array INERT = ['null', 'log'];

    /**
     * ¿Hay transporte de sockets y el tiempo real del almacén está activo? Con el default seguro
     * (`broadcasting.default` null/log) no encola ni consulta nada.
     */
    public static function enabled(): bool
    {
        $driver = config('broadcasting.default');

        return config('logistics-warehouse.realtime.enabled', true) !== false
            && is_string($driver)
            && $driver !== ''
            && !in_array($driver, self::INERT, true);
    }

    /**
     * Ventana (segundos) en la que varios cambios del mismo nodo se avisan una sola vez; es también la demora
     * del trabajo, para que al llegar la señal la escena ya incluya toda la ráfaga.
     */
    public static function debounceSeconds(): int
    {
        $seconds = config('logistics-warehouse.realtime.scene_debounce_seconds', self::DEFAULT_DEBOUNCE_SECONDS);

        return is_numeric($seconds) && (int) $seconds > 0 ? (int) $seconds : self::DEFAULT_DEBOUNCE_SECONDS;
    }
}
