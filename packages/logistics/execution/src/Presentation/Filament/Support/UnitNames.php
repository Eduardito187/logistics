<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Support;

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Infrastructure\Cache\NameCache;

/**
 * Resuelve una ETIQUETA LEGIBLE de un producto a partir del identificador de su unidad física
 * (`unit_id`) para la capa Filament de Execution.
 *
 * Los escaneos y las recepciones guardan `unit_id`, que según el origen puede ser el UUID de la unidad
 * física (tabla `shipment_units`, p. ej. los escaneos registrados desde el panel) o un código legible de
 * la etiqueta escaneada en terreno (p. ej. "U-10001"). Aquí se enriquece a una etiqueta humana (nombre
 * del producto + SKU, más la pieza física N de M si la unidad está partida) uniendo `shipment_units` con
 * `shipment_lines` en SOLO lectura mediante el query builder, sin acoplar el Eloquent del contexto
 * Shipments. El mapa id→etiqueta se cachea en Valkey con TTL corto (evita el N+1 al
 * pintar tablas e infolists). Antes se acumulaba en una propiedad estática por-id ("por request"), pero
 * bajo Octane el worker vive entre requests: esa estática crecería sin límite y serviría etiquetas
 * viejas; el caché por-id con TTL se refresca y no acumula en la memoria del proceso. NUNCA se devuelve
 * un UUID crudo ni vacío: un UUID que no resuelve a un producto conocido cae al texto "Producto".
 */
final class UnitNames
{
    /** Prefijo estable de la clave de caché de la etiqueta de UNA unidad física. */
    private const CACHE_PREFIX = 'admin:unit-name:';

    /**
     * Etiqueta legible de un producto por el `unit_id` de su unidad física:
     *  - UUID que existe en `shipment_units` → "{nombre} · {SKU}" (+ "(N de M)" si hay pieza física).
     *  - UUID que no resuelve a un producto conocido → "Producto" (nunca se expone el id crudo).
     *  - código legible de etiqueta (no UUID) → se muestra tal cual (es justo lo que ve el operador).
     *  - vacío/null → "Producto".
     */
    public static function label(?string $unitId): string
    {
        if ($unitId === null || $unitId === '') {
            return 'Producto';
        }

        // Un código legible (no UUID) se devuelve tal cual: no toca la base ni se cachea (es barato).
        if (!self::looksLikeUuid($unitId)) {
            return $unitId;
        }

        // Solo los UUID consultan la base; se cachean por id con la caché de 2 niveles (memo por-request +
        // Valkey con TTL) — nunca una estática que acumule en el proceso bajo Octane.
        return app(NameCache::class)->remember(
            self::CACHE_PREFIX.$unitId,
            static fn (): string => self::resolve($unitId),
        );
    }

    /**
     * Resuelve en LOTE las etiquetas legibles de un conjunto de `unit_id` con UN solo WHERE IN sobre
     * `shipment_units` + `shipment_lines`, y calienta el caché por-id que usa label(): así una tabla o
     * infolist Filament resuelve el set visible de una sola vez (de N consultas —una por fila/badge— a
     * una). Devuelve el mapa id→etiqueta de TODOS los ids pedidos; un código legible se devuelve tal cual
     * y un UUID no resuelto cae a "Producto": NUNCA se expone el UUID crudo ni vacío.
     *
     * @param  array<int, string|null> $ids
     * @return array<string, string>
     */
    public static function labelsFor(array $ids): array
    {
        $labels = [];
        $toQuery = self::splitReadableFromUuids($ids, $labels);

        if ($toQuery === []) {
            return $labels;
        }

        // Lo ya cacheado por-id no vuelve a la base; solo los UUID faltantes van al WHERE IN.
        $missing = self::fillFromCache($toQuery, $labels);

        if ($missing === []) {
            return $labels;
        }

        $rows = DB::table('shipment_units')
            ->leftJoin('shipment_lines', 'shipment_lines.id', '=', 'shipment_units.line_id')
            ->whereIn('shipment_units.id', $missing)
            ->get([
                'shipment_units.id',
                'shipment_lines.product_name',
                'shipment_lines.sku',
                'shipment_units.unit_index',
                'shipment_units.unit_total',
                'shipment_units.piece_index',
                'shipment_units.piece_total',
            ]);

        $cache = app(NameCache::class);

        $resolved = [];
        foreach ($rows as $row) {
            /** @var object{id: int|string, product_name: string|null, sku: string|null, unit_index: int|string|null, unit_total: int|string|null, piece_index: int|string|null, piece_total: int|string|null} $row */
            $id = (string) $row->id;
            $label = self::format($row);
            $resolved[$id] = true;
            $labels[$id] = $label;
            $cache->putString(self::CACHE_PREFIX.$id, $label);
        }

        // Un UUID pedido que no existe en shipment_units: etiqueta genérica, cacheada para no re-consultarlo.
        foreach ($missing as $uuid) {
            if (!isset($resolved[$uuid])) {
                $labels[$uuid] = 'Producto';
                $cache->putString(self::CACHE_PREFIX.$uuid, 'Producto');
            }
        }

        return $labels;
    }

    /**
     * Parte los ids pedidos: los códigos legibles (no UUID) se muestran tal cual y quedan en $labels; los
     * UUID únicos se devuelven como lista para consultarlos. Deduplica por id.
     *
     * @param  array<int, string|null> $ids
     * @param  array<string, string>   $labels mapa a enriquecer con los códigos legibles (por referencia)
     * @return list<string>
     */
    private static function splitReadableFromUuids(array $ids, array &$labels): array
    {
        $uuids = [];

        foreach ($ids as $id) {
            if (!is_string($id) || $id === '' || isset($labels[$id]) || isset($uuids[$id])) {
                continue;
            }

            if (self::looksLikeUuid($id)) {
                // Solo los UUID consultan la base; el resto es un código legible que se muestra tal cual.
                $uuids[$id] = true;
            } else {
                $labels[$id] = $id;
            }
        }

        return array_keys($uuids);
    }

    /**
     * Llena desde el caché por-id las etiquetas ya conocidas (en $labels, por referencia) y devuelve los
     * UUID que faltan consultar en la base.
     *
     * @param  list<string>          $uuids
     * @param  array<string, string> $labels mapa a enriquecer con lo cacheado (por referencia)
     * @return list<string>
     */
    private static function fillFromCache(array $uuids, array &$labels): array
    {
        $cache = app(NameCache::class);

        $missing = [];
        foreach ($uuids as $uuid) {
            $cached = $cache->cachedString(self::CACHE_PREFIX.$uuid);
            if ($cached !== null) {
                $labels[$uuid] = $cached;
            } else {
                $missing[] = $uuid;
            }
        }

        return $missing;
    }

    /**
     * Resuelve un `unit_id` (UUID) a su etiqueta legible leyendo `shipment_units` + `shipment_lines`.
     */
    private static function resolve(string $unitId): string
    {
        /** @var object{id: int|string, product_name: string|null, sku: string|null, unit_index: int|string|null, unit_total: int|string|null, piece_index: int|string|null, piece_total: int|string|null}|null $row */
        $row = DB::table('shipment_units')
            ->leftJoin('shipment_lines', 'shipment_lines.id', '=', 'shipment_units.line_id')
            ->where('shipment_units.id', $unitId)
            ->first([
                'shipment_units.id',
                'shipment_lines.product_name',
                'shipment_lines.sku',
                'shipment_units.unit_index',
                'shipment_units.unit_total',
                'shipment_units.piece_index',
                'shipment_units.piece_total',
            ]);

        if ($row === null) {
            // UUID no resuelto: nunca mostrar el identificador crudo ni vacío.
            return 'Producto';
        }

        return self::format($row);
    }

    /**
     * Da forma a la etiqueta legible de una fila `shipment_units` + `shipment_lines`: "{nombre} · {SKU}"
     * (+ "(N de M)" si hay pieza física). Si falta el nombre usa el SKU y, si faltan ambos, "Producto".
     *
     * @param object{product_name: string|null, sku: string|null, unit_index: int|string|null, unit_total: int|string|null, piece_index: int|string|null, piece_total: int|string|null} $row
     */
    private static function format(object $row): string
    {
        $name = is_string($row->product_name) ? trim($row->product_name) : '';
        $sku = is_string($row->sku) ? trim($row->sku) : '';

        // Fallback: nombre + SKU; si falta el nombre, el SKU; si faltan ambos, "Producto".
        if ($name !== '' && $sku !== '') {
            $base = "{$name} · {$sku}";
        } elseif ($name !== '') {
            $base = $name;
        } elseif ($sku !== '') {
            $base = $sku;
        } else {
            $base = 'Producto';
        }

        $piece = self::pieceSuffix($row);

        return $piece === '' ? $base : "{$base} {$piece}";
    }

    /**
     * Sufijo de la pieza física "(N de M)": la pieza fraccionada si la unidad está partida, o la unidad
     * N de M del pedido en caso contrario. Vacío si no hay nada que precisar.
     *
     * @param object{piece_index: int|string|null, piece_total: int|string|null, unit_index: int|string|null, unit_total: int|string|null} $row
     */
    private static function pieceSuffix(object $row): string
    {
        $pieceIndex = is_numeric($row->piece_index) ? (int) $row->piece_index : null;
        $pieceTotal = is_numeric($row->piece_total) ? (int) $row->piece_total : null;
        if ($pieceIndex !== null && $pieceTotal !== null && $pieceTotal > 1) {
            return "({$pieceIndex} de {$pieceTotal})";
        }

        $unitIndex = is_numeric($row->unit_index) ? (int) $row->unit_index : null;
        $unitTotal = is_numeric($row->unit_total) ? (int) $row->unit_total : null;
        if ($unitIndex !== null && $unitTotal !== null && $unitTotal > 1) {
            return "({$unitIndex} de {$unitTotal})";
        }

        return '';
    }

    /**
     * Heurística mínima para detectar un UUID (cualquier versión) y así nunca mostrarlo crudo.
     */
    private static function looksLikeUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
