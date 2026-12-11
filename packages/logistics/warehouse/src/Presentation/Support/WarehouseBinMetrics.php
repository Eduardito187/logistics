<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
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
    private function overCapacityLocations(string $nodeId): array
    {
        try {
            $capacityRows = DB::table('warehouse_locations')
                ->where('node_id', $nodeId)
                ->whereNotNull('max_volume_m3')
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
