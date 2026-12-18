<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Inteligencia DERIVADA de salud POR BIN para la capa de "modo de color" del gemelo 3D (roadmap 3D GW-002):
 * reservas vivas, reservas colgadas, sobre-capacidad, discrepancia de conteo y SKU sin código de barras, por
 * ubicación. Es el complemento por-bin del {@see WarehouseHealthReport} (que agrega a nivel de nodo): la misma
 * familia de señales, misma fuente (los read models del WMS), pero devuelta como un MAPA location_id → flags
 * para que el visor pinte cada bin según la métrica elegida.
 *
 * Devuelve SOLO primitivos (array), nunca objetos de dominio (regla 7 de caché: la forma primitiva), y es
 * TOLERANTE: si una tabla aún no existe o una consulta falla, esa señal degrada a "sin dato" en vez de romper
 * la pantalla. Todas las consultas van parametrizadas por `node_id` y se apoyan en los índices de las tablas.
 * El tiempo se mide con el reloj de PostgreSQL (`now()`), no el de PHP, para no mezclar zonas horarias de
 * `timestamptz` (memoria eloquent-timestamptz-offset). Solo PostgreSQL. NO usa estáticas memoizadoras (fuga
 * bajo Octane): se instancia por request.
 *
 * GOTCHA de unidades (memoria warehouse-truck-3d-visualization): la capacidad del bin (`max_volume_m3`) está
 * en METROS cúbicos y las dimensiones del catálogo en CENTÍMETROS; la ocupación sobre capacidad convierte
 * cm→m antes de comparar (igual que WarehouseHealthReport).
 */
final class WarehouseBinMetrics
{
    /** Tope de bins con capacidad configurada que se evalúan por volumen (acota el cálculo a escala). */
    private const int CAPACITY_BIN_CAP = 5000;

    /** Vida del caché del drilldown (segundos): refresco en vivo cada ~30s con un cálculo barato por poll. */
    private const int DRILLDOWN_CACHE_TTL_SECONDS = 15;

    /** Tope de filas ofensoras por señal en el drilldown (acota el payload de la pantalla). */
    private const int DRILLDOWN_PER_SIGNAL_CAP = 100;

    /**
     * Mapa location_id → flags de salud del bin, SOLO para los bins que tienen al menos una señal (payload
     * mínimo: los bins "sanos" no aparecen y el visor los trata como neutros). `$discrepancyThreshold` es la
     * diferencia absoluta de conteo a partir de la cual (estrictamente mayor) un conteo cíclico cuenta como
     * discrepancia.
     *
     * @return array<string, array{reserved: int, dangling: bool, over_capacity: bool, discrepancy: bool, missing_barcode: bool}>
     */
    public function forNode(string $nodeId, int $discrepancyThreshold = 5): array
    {
        if (trim($nodeId) === '') {
            return [];
        }

        // Cada señal se recolecta por separado y luego se funde en una entrada COMPLETA por bin en una sola
        // pasada: así el mapa nunca tiene shapes parciales (y el análisis estático lo valida sin fricción).
        $reservations = $this->reservations($nodeId);
        $overCapacity = array_fill_keys($this->overCapacityLocations($nodeId), true);
        $discrepancy = array_fill_keys($this->discrepancyLocations($nodeId, max(0, $discrepancyThreshold)), true);
        $missingBarcode = array_fill_keys($this->missingBarcodeLocations($nodeId), true);

        $ids = array_values(array_unique([
            ...array_keys($reservations),
            ...array_keys($overCapacity),
            ...array_keys($discrepancy),
            ...array_keys($missingBarcode),
        ]));

        /** @var array<string, array{reserved: int, dangling: bool, over_capacity: bool, discrepancy: bool, missing_barcode: bool}> $map */
        $map = [];
        foreach ($ids as $locationId) {
            $map[$locationId] = [
                'reserved' => $reservations[$locationId]['reserved'] ?? 0,
                'dangling' => $reservations[$locationId]['dangling'] ?? false,
                'over_capacity' => $overCapacity[$locationId] ?? false,
                'discrepancy' => $discrepancy[$locationId] ?? false,
                'missing_barcode' => $missingBarcode[$locationId] ?? false,
            ];
        }

        return $map;
    }

    /**
     * Drilldown del cockpit: para CADA señal de "necesita atención" devuelve la LISTA de bins/SKU ofensores,
     * ya resueltos a valores legibles (código de ubicación + «Nombre (SKU)» cuando la señal es por SKU). Con
     * `$nodeId` null agrega TODOS los nodos (vista agregada del cockpit); con un nodo concreto, solo ese.
     *
     * Es la fuente del expand inline del cockpit: SOLO lectura, tolerante (cada señal degrada a lista vacía si
     * su consulta falla) y cacheada con TTL corto para que el refresco en vivo (poll ~30s) sea barato. Cada
     * lista se acota a {@see self::DRILLDOWN_PER_SIGNAL_CAP} filas para no inflar el payload de la pantalla.
     * Nunca muestra UUID ni "bulto": el bin se identifica por su código y el producto por «Nombre (SKU)».
     *
     * @return array{
     *     dangling: list<array{location: string, detail: string}>,
     *     over_capacity: list<array{location: string, detail: string}>,
     *     missing_barcode: list<array{location: string, detail: string}>,
     *     missing_geometry: list<array{location: string, detail: string}>,
     *     discrepancy: list<array{location: string, detail: string}>,
     * }
     */
    public function attentionDrilldown(?string $nodeId, int $discrepancyThreshold = 5): array
    {
        $cacheKey = 'admin:warehouse-cockpit:drilldown:'.($nodeId ?? 'all').':'.max(0, $discrepancyThreshold);

        /** @var array{dangling: list<array{location: string, detail: string}>, over_capacity: list<array{location: string, detail: string}>, missing_barcode: list<array{location: string, detail: string}>, missing_geometry: list<array{location: string, detail: string}>, discrepancy: list<array{location: string, detail: string}>} $result */
        $result = Cache::remember(
            $cacheKey,
            self::DRILLDOWN_CACHE_TTL_SECONDS,
            function () use ($nodeId, $discrepancyThreshold): array {
                // Filas crudas (location_id + sku opcional) por señal, cada una acotada y tolerante.
                $dangling = $this->danglingRows($nodeId);
                $overCapacity = $this->locationsAsRows($this->overCapacityLocations($nodeId));
                $missingBarcode = $this->missingBarcodeRows($nodeId);
                $missingGeometry = $this->locationsAsRows($this->missingGeometryLocations($nodeId));
                $discrepancy = $this->discrepancyRows($nodeId, max(0, $discrepancyThreshold));

                // Resuelve TODOS los códigos de ubicación en una sola consulta (sin N+1).
                /** @var array<string, true> $ids */
                $ids = [];
                foreach ([$dangling, $overCapacity, $missingBarcode, $missingGeometry, $discrepancy] as $rows) {
                    foreach ($rows as $row) {
                        $ids[$row['location_id']] = true;
                    }
                }
                $codes = $this->locationCodes(array_keys($ids));

                return [
                    'dangling' => $this->resolveRows($dangling, $codes),
                    'over_capacity' => $this->resolveRows($overCapacity, $codes),
                    'missing_barcode' => $this->resolveRows($missingBarcode, $codes),
                    'missing_geometry' => $this->resolveRows($missingGeometry, $codes),
                    'discrepancy' => $this->resolveRows($discrepancy, $codes),
                ];
            },
        );

        return $result;
    }

    /**
     * Resuelve filas crudas (location_id + sku opcional) a filas legibles del drilldown: el código del bin
     * (o "Unknown location" si ya no existe) y «Nombre (SKU)» cuando la señal es por SKU (cadena vacía si no).
     *
     * @param  list<array{location_id: string, sku: string|null}> $rows
     * @param  array<string, string>                              $codes
     * @return list<array{location: string, detail: string}>
     */
    private function resolveRows(array $rows, array $codes): array
    {
        // Nombres resueltos EN LOTE para los SKUs presentes (un solo WHERE IN), nunca un WHERE por fila.
        $skus = [];
        foreach ($rows as $row) {
            if ($row['sku'] !== null && $row['sku'] !== '') {
                $skus[] = $row['sku'];
            }
        }
        $labels = WarehouseProductNames::labels(array_values($skus));

        /** @var list<array{location: string, detail: string}> $out */
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'location' => $codes[$row['location_id']] ?? __('Unknown location'),
                'detail' => $row['sku'] !== null && $row['sku'] !== '' ? ($labels[$row['sku']] ?? $row['sku']) : '',
            ];
        }

        return $out;
    }

    /**
     * Filas de reservas COLGADAS (reservado > cantidad vigente) con su SKU: el almacenero las libera a mano.
     *
     * @return list<array{location_id: string, sku: string}>
     */
    private function danglingRows(?string $nodeId): array
    {
        try {
            $query = DB::table('warehouse_location_inventory')
                ->whereColumn('reserved', '>', 'quantity');
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }
            $rows = $query->limit(self::DRILLDOWN_PER_SIGNAL_CAP)->get(['location_id', 'sku']);
        } catch (Throwable) {
            return [];
        }

        /** @var list<array{location_id: string, sku: string}> $out */
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['location_id' => (string) $row->location_id, 'sku' => (string) $row->sku];
        }

        return $out;
    }

    /**
     * Filas (ubicación, SKU) con stock vigente cuyo SKU NO tiene código de barras mapeado (no se escanea).
     *
     * @return list<array{location_id: string, sku: string}>
     */
    private function missingBarcodeRows(?string $nodeId): array
    {
        try {
            $query = DB::table('warehouse_location_inventory AS inv')
                ->where('inv.quantity', '>', 0)
                ->whereNotExists(static fn (Builder $sub): Builder => $sub
                    ->from('warehouse_product_barcodes AS b')
                    ->whereColumn('b.sku', 'inv.sku')
                    ->selectRaw('1'));
            if ($nodeId !== null) {
                $query->where('inv.node_id', $nodeId);
            }
            $rows = $query->limit(self::DRILLDOWN_PER_SIGNAL_CAP)->get(['inv.location_id AS location_id', 'inv.sku AS sku']);
        } catch (Throwable) {
            return [];
        }

        /** @var list<array{location_id: string, sku: string}> $out */
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['location_id' => (string) $row->location_id, 'sku' => (string) $row->sku];
        }

        return $out;
    }

    /**
     * Filas (ubicación, SKU) con conteo cíclico cuya diferencia absoluta supera el umbral en los últimos 30
     * días. Deduplica por par (ubicación, SKU): un par que falló varias veces aparece una sola vez.
     *
     * @return list<array{location_id: string, sku: string}>
     */
    private function discrepancyRows(?string $nodeId, int $threshold): array
    {
        try {
            $query = DB::table('warehouse_cycle_counts')
                ->whereRaw('ABS(delta) > ?', [$threshold])
                ->whereRaw("counted_at >= now() - interval '30 days'");
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }
            $rows = $query->distinct()->limit(self::DRILLDOWN_PER_SIGNAL_CAP)->get(['location_id', 'sku']);
        } catch (Throwable) {
            return [];
        }

        /** @var list<array{location_id: string, sku: string}> $out */
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['location_id' => (string) $row->location_id, 'sku' => (string) $row->sku];
        }

        return $out;
    }

    /**
     * Ubicaciones ACTIVAS sin geometría cargada (sin posición x/y/z): no se dibujan en el gemelo 3D. Es el
     * complemento por-bin de la métrica agregada homónima de {@see WarehouseHealthReport}.
     *
     * @return list<string>
     */
    private function missingGeometryLocations(?string $nodeId): array
    {
        try {
            $query = DB::table('warehouse_locations')
                ->where('active', true)
                ->where(static fn (Builder $w): Builder => $w->whereNull('pos_x')->orWhereNull('pos_y')->orWhereNull('pos_z'));
            if ($nodeId !== null) {
                $query->where('node_id', $nodeId);
            }
            $ids = $query->limit(self::DRILLDOWN_PER_SIGNAL_CAP)->pluck('id');
        } catch (Throwable) {
            return [];
        }

        /** @var list<string> $out */
        $out = [];
        foreach ($ids as $id) {
            $out[] = (string) $id;
        }

        return $out;
    }

    /**
     * Convierte una lista de ids de ubicación (señales sin SKU, p. ej. sobre-capacidad o geometría) al shape
     * de fila común del drilldown, con `sku` nulo.
     *
     * @param  list<string>                                $locationIds
     * @return list<array{location_id: string, sku: null}>
     */
    private function locationsAsRows(array $locationIds): array
    {
        /** @var list<array{location_id: string, sku: null}> $out */
        $out = [];
        foreach ($locationIds as $locationId) {
            $out[] = ['location_id' => $locationId, 'sku' => null];
        }

        return $out;
    }

    /**
     * Mapa id→código legible de ubicación, en una sola consulta tolerante (sin N+1). Las ubicaciones que ya
     * no existen quedan fuera del mapa y el cockpit las muestra como "Unknown location".
     *
     * @param  list<string>          $locationIds
     * @return array<string, string>
     */
    private function locationCodes(array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        try {
            $rows = DB::table('warehouse_locations')->whereIn('id', $locationIds)->get(['id', 'code']);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->id] = (string) $row->code;
        }

        return $map;
    }

    /**
     * Reservas por ubicación: unidades reservadas (suma) y si alguna fila quedó COLGADA (reservado > cantidad
     * vigente, igual proxy que WarehouseHealthReport). Agrega por `location_id`.
     *
     * @return array<string, array{reserved: int, dangling: bool}>
     */
    private function reservations(string $nodeId): array
    {
        try {
            $rows = DB::table('warehouse_location_inventory')
                ->where('node_id', $nodeId)
                ->where('reserved', '>', 0)
                ->get(['location_id', 'quantity', 'reserved']);
        } catch (Throwable) {
            return [];
        }

        /** @var array<string, array{reserved: int, dangling: bool}> $out */
        $out = [];
        foreach ($rows as $row) {
            $locationId = (string) $row->location_id;
            $reserved = (int) $row->reserved;
            $quantity = (int) $row->quantity;
            if (!isset($out[$locationId])) {
                $out[$locationId] = ['reserved' => 0, 'dangling' => false];
            }
            $out[$locationId]['reserved'] += $reserved;
            if ($reserved > $quantity) {
                $out[$locationId]['dangling'] = true;
            }
        }

        return $out;
    }

    /**
     * Ubicaciones SOBRE capacidad por volumen: `max_volume_m3` definido y volumen usado (Σ cantidad × volumen
     * del producto, cm→m) por encima de ese máximo. Misma técnica batcheada y tolerante que
     * WarehouseHealthReport::overCapacityBins, pero devolviendo el conjunto de ids (no el conteo).
     *
     * @return list<string>
     */
    private function overCapacityLocations(?string $nodeId): array
    {
        try {
            $capacityQuery = DB::table('warehouse_locations')
                ->whereNotNull('max_volume_m3');
            if ($nodeId !== null) {
                $capacityQuery->where('node_id', $nodeId);
            }
            $capacityRows = $capacityQuery
                ->limit(self::CAPACITY_BIN_CAP)
                ->get(['id', 'max_volume_m3']);
            if ($capacityRows->isEmpty()) {
                return [];
            }

            /** @var array<string, float> $capacityByLocation */
            $capacityByLocation = [];
            foreach ($capacityRows as $row) {
                $capacityByLocation[(string) $row->id] = (float) $row->max_volume_m3;
            }

            $invRows = DB::table('warehouse_location_inventory')
                ->whereIn('location_id', array_keys($capacityByLocation))
                ->where('quantity', '>', 0)
                ->get(['location_id', 'sku', 'quantity']);
            if ($invRows->isEmpty()) {
                return [];
            }

            /** @var array<string, true> $skuSet */
            $skuSet = [];
            foreach ($invRows as $row) {
                $skuSet[(string) $row->sku] = true;
            }
            $volumeBySku = $this->catalogUnitVolumeM3(array_keys($skuSet));
            if ($volumeBySku === []) {
                return [];
            }

            /** @var array<string, float> $usedByLocation */
            $usedByLocation = [];
            foreach ($invRows as $row) {
                $unitVolume = $volumeBySku[(string) $row->sku] ?? null;
                if ($unitVolume === null) {
                    continue;
                }
                $locationId = (string) $row->location_id;
                $usedByLocation[$locationId] = ($usedByLocation[$locationId] ?? 0.0) + $unitVolume * (int) $row->quantity;
            }

            $over = [];
            foreach ($usedByLocation as $locationId => $usedVolume) {
                if ($usedVolume > ($capacityByLocation[$locationId] ?? INF)) {
                    $over[] = $locationId;
                }
            }

            return $over;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Ubicaciones con discrepancia de conteo en los últimos 30 días: algún conteo cíclico cuya diferencia
     * absoluta supera el umbral. Ventana acotada y relevante para la operación del día.
     *
     * @return list<string>
     */
    private function discrepancyLocations(string $nodeId, int $threshold): array
    {
        try {
            $rows = DB::table('warehouse_cycle_counts')
                ->where('node_id', $nodeId)
                ->whereRaw('ABS(delta) > ?', [$threshold])
                ->whereRaw("counted_at >= now() - interval '30 days'")
                ->distinct()
                ->pluck('location_id');
        } catch (Throwable) {
            return [];
        }

        /** @var list<string> $out */
        $out = [];
        foreach ($rows as $id) {
            $out[] = (string) $id;
        }

        return $out;
    }

    /**
     * Ubicaciones que guardan stock de algún SKU SIN código de barras mapeado (no se puede escanear el bin).
     *
     * @return list<string>
     */
    private function missingBarcodeLocations(string $nodeId): array
    {
        try {
            $rows = DB::table('warehouse_location_inventory AS inv')
                ->where('inv.node_id', $nodeId)
                ->where('inv.quantity', '>', 0)
                ->whereNotExists(static fn (Builder $sub): Builder => $sub
                    ->from('warehouse_product_barcodes AS b')
                    ->whereColumn('b.sku', 'inv.sku')
                    ->selectRaw('1'))
                ->distinct()
                ->pluck('inv.location_id');
        } catch (Throwable) {
            return [];
        }

        /** @var list<string> $out */
        $out = [];
        foreach ($rows as $id) {
            $out[] = (string) $id;
        }

        return $out;
    }

    /**
     * Volumen unitario (m³) por SKU leído del catálogo (commerce_products, dimensiones en cm), en una sola
     * consulta batcheada y tolerante. cm→m: (l/100)·(w/100)·(h/100). Omite SKU sin las tres dimensiones.
     *
     * @param  list<string>         $skus
     * @return array<string, float>
     */
    private function catalogUnitVolumeM3(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $rows = DB::table('commerce_products')
                ->whereIn('canonical_sku', $skus)
                ->get(['canonical_sku', 'length_cm', 'width_cm', 'height_cm']);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            if ($row->length_cm === null || $row->width_cm === null || $row->height_cm === null) {
                continue;
            }
            $map[(string) $row->canonical_sku] = ((float) $row->length_cm / 100)
                * ((float) $row->width_cm / 100)
                * ((float) $row->height_cm / 100);
        }

        return $map;
    }
}
