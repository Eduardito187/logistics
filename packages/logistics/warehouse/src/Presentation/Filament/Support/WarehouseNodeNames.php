<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve el NOMBRE legible de un nodo de la red (UUID de `network_nodes`) para la capa Filament de
 * Warehouse, y provee el mapa id→nombre para los Select buscables (NUNCA UUID a la vista).
 *
 * Lectura cross-context en SOLO lectura mediante el query builder (sin acoplar el Eloquent de Network):
 * el contexto se mantiene autónomo. El mapa se cachea en Valkey con TTL corto para evitar el N+1 al pintar
 * tablas/formularios; nunca se memoiza en estática (fuga bajo Octane). Degrada a mapa vacío si la tabla no
 * existe todavía.
 */
final class WarehouseNodeNames
{
    /** Vida del caché del mapa (segundos); los nodos casi no cambian, 60s de staleness es aceptable. */
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Nombre de un nodo por su id, o un texto neutro si el id es vacío o el nodo ya no existe.
     */
    public static function label(?string $nodeId): string
    {
        if ($nodeId === null || $nodeId === '') {
            return __('Unknown node');
        }

        return self::map()[$nodeId] ?? __('Unknown node');
    }

    /**
     * Mapa id→nombre de todos los nodos de la red, para `Select::options()`.
     *
     * @return array<string, string>
     */
    public static function map(): array
    {
        return Cache::remember(
            'admin:node-names:warehouse',
            self::CACHE_TTL_SECONDS,
            static function (): array {
                $map = [];
                try {
                    foreach (DB::table('network_nodes')->orderBy('name')->get(['id', 'name']) as $row) {
                        $map[(string) $row->id] = (string) $row->name;
                    }
                } catch (\Throwable) {
                    return [];
                }

                return $map;
            },
        );
    }
}
