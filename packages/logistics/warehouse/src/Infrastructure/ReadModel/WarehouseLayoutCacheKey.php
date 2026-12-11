<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\ReadModel;

/**
 * Claves de caché (Valkey) del layout 3D de un nodo (W-068). Centraliza la convención para que la usen por
 * igual el caché que la puebla ({@see WarehouseLayoutCache}) al leer y el observador del outbox al invalidar.
 *
 * Dos clases de clave:
 *  - la ENTRADA del layout de un nodo: lleva la "generación" vigente del nodo, así al subirla la entrada
 *    vieja deja de consultarse sin borrarla (invalidación sin borrado por patrón);
 *  - el CONTADOR de generación por nodo: un entero que el observador sube cuando un hecho cambia el layout de
 *    ese nodo. El TTL de la entrada es la red de seguridad por si el contador se pierde (caché volátil).
 *
 * El prefijo lleva el nombre del contexto para no colisionar con otros bounded contexts. Subir la versión del
 * prefijo si cambia la forma primitiva del layout.
 */
final class WarehouseLayoutCacheKey
{
    private const string PREFIX = 'logistics:warehouse:layout:v1:';

    private const string GENERATION_PREFIX = 'logistics:warehouse:layout:gen:';

    /**
     * Clave de la entrada del layout de un nodo: generación vigente + id del nodo.
     */
    public static function forNode(int $generation, string $nodeId): string
    {
        return self::PREFIX.'g'.$generation.':'.$nodeId;
    }

    /**
     * Clave del contador de generación de un nodo (se sube al invalidar).
     */
    public static function generationForNode(string $nodeId): string
    {
        return self::GENERATION_PREFIX.$nodeId;
    }
}
