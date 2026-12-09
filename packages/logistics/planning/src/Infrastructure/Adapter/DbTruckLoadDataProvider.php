<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Adapter;

use Illuminate\Support\Facades\DB;
use Logistics\Planning\Application\Contract\TruckLoadDataProvider;
use Logistics\Planning\Application\ReadModel\TruckLoadData;
use Logistics\Planning\Domain\ValueObject\LoadItem;
use Throwable;

/**
 * Implementación del puerto TruckLoadDataProvider leyendo, de solo lectura y en LOTE, los contextos que
 * conoce la Infrastructure: Flota (`fleet_vehicles`), Planificación (`planning_plans`,
 * `planning_plan_stops`), Envíos (`shipment_lines`) y Catálogo (`commerce_products`).
 *
 * Qué arma: la foto del cajón del vehículo + los bultos del plan de ese día agrupados por SKU (una caja por
 * producto, con la cantidad total), con sus medidas L×A×H y su peso leídos del catálogo. Contrato
 * cross-context solo por nombres de tabla/columna (sin composer require), igual que ShipmentBoxReader.
 *
 * Tolerante en cada paso (try/catch → degrada): si una tabla no existe o una consulta falla, ese dato
 * queda vacío y la página no se rompe. Un bulto sin medidas en el catálogo queda sin dimensiones y el
 * planificador lo marca como "no colocado". Devuelve null solo si el vehículo no existe.
 */
final class DbTruckLoadDataProvider implements TruckLoadDataProvider
{
    /** Tope de ids por consulta whereIn. */
    private const CHUNK_SIZE = 500;

    public function forVehicleAndDate(string $vehicleId, string $planDate): ?TruckLoadData
    {
        $vehicle = $this->vehicle($vehicleId);
        if ($vehicle === null) {
            return null;
        }

        $planId = $this->planId($vehicleId, $planDate);
        $planExists = $planId !== null;

        $items = $planId === null ? [] : $this->itemsForPlan($planId);

        return new TruckLoadData(
            plate: $vehicle['plate'],
            cargoLengthCm: $vehicle['cargo_l'],
            cargoWidthCm: $vehicle['cargo_w'],
            cargoHeightCm: $vehicle['cargo_h'],
            capacityKg: $vehicle['capacity_kg'],
            capacityM3: $vehicle['capacity_m3'],
            items: $items,
            planExists: $planExists,
        );
    }

    /**
     * Foto del cajón del vehículo. Null si no existe o la consulta falla.
     *
     * @return array{plate: string, cargo_l: float|null, cargo_w: float|null, cargo_h: float|null, capacity_kg: float, capacity_m3: float}|null
     */
    private function vehicle(string $vehicleId): ?array
    {
        if (trim($vehicleId) === '') {
            return null;
        }

        try {
            $row = DB::table('fleet_vehicles')
                ->where('id', $vehicleId)
                ->first(['plate', 'capacity_kg', 'capacity_m3', 'cargo_length_cm', 'cargo_width_cm', 'cargo_height_cm']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $data = (array) $row;

        return [
            'plate' => isset($data['plate']) && is_scalar($data['plate']) ? (string) $data['plate'] : '',
            'cargo_l' => $this->floatOrNull($data['cargo_length_cm'] ?? null),
            'cargo_w' => $this->floatOrNull($data['cargo_width_cm'] ?? null),
            'cargo_h' => $this->floatOrNull($data['cargo_height_cm'] ?? null),
            'capacity_kg' => $this->floatOrNull($data['capacity_kg'] ?? null) ?? 0.0,
            'capacity_m3' => $this->floatOrNull($data['capacity_m3'] ?? null) ?? 0.0,
        ];
    }

    /**
     * Id del plan de ese camión para ese día (unique por plan_date + vehicle_id). Null si no hay o falla.
     */
    private function planId(string $vehicleId, string $planDate): ?string
    {
        try {
            $row = DB::table('planning_plans')
                ->where('vehicle_id', $vehicleId)
                ->whereDate('plan_date', $planDate)
                ->first(['id']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $data = (array) $row;

        return isset($data['id']) && is_scalar($data['id']) ? (string) $data['id'] : null;
    }

    /**
     * Bultos del plan agrupados por SKU (una caja por producto con su cantidad total), con medidas y peso
     * del catálogo. Lee las paradas → envíos → líneas en lote y une con el catálogo por canonical_sku.
     *
     * @return list<LoadItem>
     */
    private function itemsForPlan(string $planId): array
    {
        $shipmentIds = $this->shipmentIds($planId);
        if ($shipmentIds === []) {
            return [];
        }

        // Líneas de los envíos del plan, agregadas por SKU: cantidad total y un nombre legible por SKU.
        /** @var array<string, array{qty: int, name: string}> $bySku */
        $bySku = [];
        foreach (array_chunk($shipmentIds, self::CHUNK_SIZE) as $chunk) {
            foreach ($this->lines($chunk) as $line) {
                $sku = $line['sku'];
                if ($sku === '') {
                    continue;
                }
                if (!isset($bySku[$sku])) {
                    $bySku[$sku] = ['qty' => 0, 'name' => $line['name']];
                }
                $bySku[$sku]['qty'] += $line['qty'];
                if ($bySku[$sku]['name'] === '' && $line['name'] !== '') {
                    $bySku[$sku]['name'] = $line['name'];
                }
            }
        }

        if ($bySku === []) {
            return [];
        }

        // Las claves numéricas de $bySku se convierten a int en PHP: se normalizan a string para el catálogo.
        $skus = array_map(static fn (int | string $sku): string => (string) $sku, array_keys($bySku));
        $specs = $this->catalogSpecs($skus);

        $items = [];
        foreach ($bySku as $skuKey => $agg) {
            if ($agg['qty'] < 1) {
                continue;
            }
            $sku = (string) $skuKey;
            $spec = $specs[$sku] ?? null;
            // Nombre del catálogo primero; si no, el nombre de la línea; nunca vacío (cae al propio SKU).
            $name = $spec['name'] ?? '';
            if ($name === '') {
                $name = $agg['name'];
            }
            if ($name === '') {
                $name = $sku;
            }

            $items[] = LoadItem::of(
                sku: $sku,
                label: $name,
                lengthCm: $spec['length_cm'] ?? null,
                widthCm: $spec['width_cm'] ?? null,
                heightCm: $spec['height_cm'] ?? null,
                weightKg: $spec['weight_kg'] ?? null,
                quantity: $agg['qty'],
            );
        }

        // Orden estable por etiqueta para que la lista no dependa del orden del hash del agrupado.
        // usort conserva la lista (claves 0..n), así que no hace falta array_values.
        usort($items, static fn (LoadItem $a, LoadItem $b): int => [$a->label, $a->sku] <=> [$b->label, $b->sku]);

        return $items;
    }

    /**
     * Ids de envío de las paradas del plan. Tolerante: vacío si falla.
     *
     * @return list<string>
     */
    private function shipmentIds(string $planId): array
    {
        try {
            /** @var list<string> $ids */
            $ids = DB::table('planning_plan_stops')
                ->where('plan_id', $planId)
                ->pluck('shipment_id')
                ->map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '')
                ->filter(static fn (string $id): bool => $id !== '')
                ->unique()
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }

        return $ids;
    }

    /**
     * Líneas (sku, nombre, cantidad) de un lote de envíos. Tolerante: vacío si falla.
     *
     * @param  list<string>                                     $shipmentIds
     * @return list<array{sku: string, name: string, qty: int}>
     */
    private function lines(array $shipmentIds): array
    {
        try {
            $rows = DB::table('shipment_lines')
                ->whereIn('shipment_id', $shipmentIds)
                ->get(['sku', 'product_name', 'quantity']);
        } catch (Throwable) {
            return [];
        }

        $lines = [];
        foreach ($rows as $row) {
            $data = (array) $row;
            $lines[] = [
                'sku' => isset($data['sku']) && is_scalar($data['sku']) ? trim((string) $data['sku']) : '',
                'name' => isset($data['product_name']) && is_scalar($data['product_name']) ? trim((string) $data['product_name']) : '',
                'qty' => isset($data['quantity']) && is_numeric($data['quantity']) ? (int) $data['quantity'] : 0,
            ];
        }

        return $lines;
    }

    /**
     * Medidas físicas y nombre del catálogo por canonical_sku, en lote. Tolerante: vacío si el catálogo no
     * está desplegado o la consulta falla (los bultos quedan sin dimensiones → no colocados).
     *
     * @param  list<string>                                                                                                                  $skus
     * @return array<string, array{name: string, length_cm: float|null, width_cm: float|null, height_cm: float|null, weight_kg: float|null}>
     */
    private function catalogSpecs(array $skus): array
    {
        $specs = [];
        foreach (array_chunk($skus, self::CHUNK_SIZE) as $chunk) {
            try {
                $rows = DB::table('commerce_products')
                    ->whereIn('canonical_sku', $chunk)
                    ->get(['canonical_sku', 'name', 'length_cm', 'width_cm', 'height_cm', 'weight_kg']);
            } catch (Throwable) {
                return $specs;
            }

            foreach ($rows as $row) {
                $data = (array) $row;
                $sku = isset($data['canonical_sku']) && is_scalar($data['canonical_sku']) ? (string) $data['canonical_sku'] : '';
                if ($sku === '') {
                    continue;
                }
                $specs[$sku] = [
                    'name' => isset($data['name']) && is_scalar($data['name']) ? trim((string) $data['name']) : '',
                    'length_cm' => $this->floatOrNull($data['length_cm'] ?? null),
                    'width_cm' => $this->floatOrNull($data['width_cm'] ?? null),
                    'height_cm' => $this->floatOrNull($data['height_cm'] ?? null),
                    'weight_kg' => $this->floatOrNull($data['weight_kg'] ?? null),
                ];
            }
        }

        return $specs;
    }

    private function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
